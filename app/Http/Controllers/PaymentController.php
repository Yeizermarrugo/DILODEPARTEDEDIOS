<?php

namespace App\Http\Controllers;

use App\Models\Donation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    /** Campos de ePayco que muestra el comprobante en /gracias. Ningún otro sale al público. */
    private const RECEIPT_FIELDS = [
        'x_ref_payco', 'x_id_invoice', 'x_approval_code', 'x_amount', 'x_currency_code',
        'x_bank_name', 'x_transaction_state', 'x_transaction_date', 'x_description',
        'x_type_payment', 'x_payment_method', 'x_response_reason_text', 'x_errorcode',
    ];

    /**
     * Comprobante público de una donación.
     *
     * Solo acepta el hash que ePayco añade a la URL de respuesta; las referencias
     * numéricas son consecutivas y permitirían recorrer donaciones ajenas.
     */
    public function receipt(Request $request): JsonResponse
    {
        $ref = $request->query('ref_payco') ?? $request->query('x_ref_payco');

        if (! $ref) {
            return response()->json(['error' => 'Sin parámetros'], 400);
        }

        if (! is_string($ref) || ! preg_match('/^[A-Za-z0-9]{16,100}$/', $ref) || ctype_digit($ref)) {
            return response()->json(['error' => 'No encontrado'], 404);
        }

        // remember() no guarda null: una donación aún sin registrar se vuelve a consultar
        $receipt = Cache::remember("donation-receipt-{$ref}", 300, function () use ($ref) {
            $donation = Donation::where('ref_payco_hash', $ref)->first() ?? $this->fetchFromEpayco($ref);

            if (! $donation) {
                return null;
            }

            // Registros antiguos guardaron el JSON codificado dos veces
            $raw = $donation->raw_response;
            $raw = is_string($raw) ? json_decode($raw, true) : $raw;

            return Arr::only($raw ?? [], self::RECEIPT_FIELDS);
        });

        return $receipt === null
            ? response()->json(['error' => 'No encontrado'], 404)
            : response()->json(['raw_response' => $receipt]);
    }

    /** Datos de la transacción según ePayco, o null si no responde o no es de este comercio. */
    private function queryEpayco(string $ref): ?array
    {
        try {
            $response = Http::timeout(8)->get('https://secure.epayco.co/validation/v1/reference/'.rawurlencode($ref));
            $data = $response->json('data');
        } catch (\Exception $e) {
            Log::error('Error consultando ePayco API', ['error' => $e->getMessage(), 'ref' => $ref]);

            return null;
        }

        if (! $response->successful() || $response->json('success') !== true || ! is_array($data)) {
            return null;
        }

        $merchantId = (string) config('services.epayco.customer_id');

        if ($merchantId === '' || (string) ($data['x_cust_id_cliente'] ?? '') !== $merchantId) {
            Log::warning('Referencia ePayco de otro comercio', ['ref' => $ref]);

            return null;
        }

        return $data;
    }

    private function fetchFromEpayco(string $ref): ?Donation
    {
        $data = $this->queryEpayco($ref);

        if ($data === null) {
            return null;
        }

        try {
            return Donation::updateOrCreate(
                ['ref_payco' => (string) $data['x_ref_payco']],
                [
                    'ref_payco_hash' => $ref,
                    'transaction_id' => (string) $data['x_transaction_id'],
                    'amount' => $data['x_amount'],
                    'currency' => $data['x_currency_code'],
                    'status' => $data['x_transaction_state'],
                    'description' => $data['x_description'],
                    'bank_name' => $data['x_bank_name'],
                    'customer_name' => trim(($data['x_customer_name'] ?? '').' '.($data['x_customer_lastname'] ?? '')),
                    'customer_email' => $data['x_customer_email'] ?? null,
                    'raw_response' => $data,
                ]
            );
        } catch (\Exception $e) {
            Log::error('Error consultando ePayco API', ['error' => $e->getMessage(), 'ref' => $ref]);

            return null;
        }
    }

    public function confirmation(Request $request)
    {
        // Log de entrada: Primer paso de auditoría (saber que ePayco tocó el server)
        Log::info("Webhook ePayco Iniciado", ['ref' => $request->input('x_ref_payco')]);

        $p_cust_id_cliente = config('services.epayco.customer_id');
        $p_key = config('services.epayco.p_key');

        // Datos crudos de ePayco
        $x_ref_payco = $request->input('x_ref_payco');
        $x_transaction_id = $request->input('x_transaction_id');
        $x_amount = $request->input('x_amount');
        $x_currency_code = $request->input('x_currency_code');
        $x_signature = $request->input('x_signature');

        // VALIDACIÓN DE FIRMA CORREGIDA
        // Nota: ePayco a veces manda el monto como "5000.00", eso debe coincidir exacto.
        $signature_local = hash('sha256', $p_cust_id_cliente . '^' . $p_key . '^' . $x_ref_payco . '^' . $x_transaction_id . '^' . $x_amount . '^' . $x_currency_code);

        // Sin credenciales configuradas la firma sería calculable por cualquiera
        if (! $p_cust_id_cliente || ! $p_key || ! hash_equals($signature_local, (string) $x_signature)) {
            Log::warning("Firma inválida - Posible intento de fraude", [
                'ref' => $x_ref_payco,
                'ip' => $request->ip()
            ]);
            return response()->json(['error' => 'Invalid signature'], 400);
        }

        // La firma no cubre el estado ni los datos del donante: se toman de ePayco si responde
        $verified = $this->queryEpayco((string) $x_ref_payco);

        if ($verified !== null && (string) ($verified['x_ref_payco'] ?? '') !== (string) $x_ref_payco) {
            $verified = null;
        }

        $data = $verified ?? $request->all();
        $status_text = $this->statusFrom($data);

        try {
            DB::beginTransaction();

            $donation = Donation::where('ref_payco', $x_ref_payco)->lockForUpdate()->first()
                ?? new Donation(['ref_payco' => $x_ref_payco]);

            if ($verified === null) {
                Log::warning('Webhook ePayco sin verificar contra la API', ['ref' => $x_ref_payco, 'estado' => $status_text]);

                if (! $this->isPlausibleTransition($donation->status, $status_text)) {
                    DB::rollBack();

                    return response('OK', 200);
                }
            }

            $donation->fill([
                'ref_payco_hash' => $donation->ref_payco_hash ?? $request->input('x_ref_payco_hash'),
                'transaction_id' => $x_transaction_id,
                'amount'         => $x_amount,
                'currency'       => $x_currency_code,
                'status'         => $status_text,
                'description'    => $data['x_description'] ?? null,
                'bank_name'      => $data['x_bank_name'] ?? null,
                'receipt_number' => $data['x_approval_code'] ?? null,
                'ip_address'     => $data['x_ip'] ?? $data['x_customer_ip'] ?? null,
                'customer_name'  => trim(($data['x_customer_name'] ?? '').' '.($data['x_customer_lastname'] ?? '')),
                'customer_email' => $data['x_customer_email'] ?? null,
                'customer_phone' => $data['x_customer_phone'] ?? null,
                'raw_response'   => $data,
            ])->save();

            DB::commit();

            Cache::forget("donation-receipt-{$donation->ref_payco_hash}");

            return response('OK', 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::critical("Fallo crítico en Webhook ePayco", [
                'error' => $e->getMessage(),
                'ref' => $x_ref_payco
            ]);
            return response('Error', 500);
        }
    }

    private function statusFrom(array $data): string
    {
        $states = [1 => 'Aceptada', 2 => 'Rechazada', 3 => 'Pendiente', 4 => 'Fallida', 6 => 'Reversada'];
        $name = $data['x_transaction_state'] ?? null;

        return $states[(int) ($data['x_cod_transaction_state'] ?? 0)]
            ?? (in_array($name, $states, true) ? $name : 'Desconocido');
    }

    /** Sin confirmación de ePayco, un estado final solo admite repetirse o pasar de aceptado a reversado. */
    private function isPlausibleTransition(?string $from, string $to): bool
    {
        return ! in_array($from, ['Aceptada', 'Rechazada', 'Fallida', 'Reversada'], true)
            || $from === $to
            || ($from === 'Aceptada' && $to === 'Reversada');
    }
}
