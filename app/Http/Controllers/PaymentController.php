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

    private function fetchFromEpayco(string $ref): ?Donation
    {
        try {
            $response = Http::timeout(10)->get("https://secure.epayco.co/validation/v1/reference/{$ref}");
            $data = $response->json('data');

            if (! $response->successful() || $response->json('success') !== true || ! is_array($data)) {
                return null;
            }

            $merchantId = (string) config('services.epayco.customer_id');

            if ($merchantId === '' || (string) ($data['x_cust_id_cliente'] ?? '') !== $merchantId) {
                Log::warning('Referencia ePayco de otro comercio', ['ref' => $ref]);

                return null;
            }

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

        $states = [
            1 => 'Aceptada',
            2 => 'Rechazada',
            3 => 'Pendiente',
            4 => 'Fallida',
            6 => 'Reversada'
        ];

        $cod_state = (int) $request->input('x_cod_transaction_state');
        $status_text = $states[$cod_state] ?? 'Desconocido';

        try {
            DB::beginTransaction();

            $donation = Donation::updateOrCreate(
                ['ref_payco' => $x_ref_payco],
                [
                    'ref_payco_hash' => $request->input('x_ref_payco_hash'), // hash del JSON
                    'transaction_id' => $x_transaction_id,
                    'amount'         => $x_amount,
                    'currency'       => $x_currency_code,
                    'status'         => $status_text,
                    'description'    => $request->input('x_description'),

                    // Campos de Auditoría extraídos de ePayco
                    'bank_name'      => $request->input('x_bank_name'),
                    'receipt_number' => $request->input('x_approval_code'), // Código de aprobación del banco
                    'ip_address'     => $request->input('x_ip'),

                    // Datos del Donante
                    'customer_name'  => trim($request->input('x_customer_name') . ' ' . $request->input('x_customer_lastname')),
                    'customer_email' => $request->input('x_customer_email'),
                    'customer_phone' => $request->input('x_customer_phone'),

                    // Guardamos el JSON completo por si ePayco cambia parámetros en el futuro
                    'raw_response'   => $request->all()
                ]
            );

            DB::commit();

            // Si el pago es exitoso, aquí puedes lanzar un Job para el correo
            if ($cod_state === 1) {
                // Mail::to($donation->customer_email)->send(new ThanksForDonation($donation));
            }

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
}