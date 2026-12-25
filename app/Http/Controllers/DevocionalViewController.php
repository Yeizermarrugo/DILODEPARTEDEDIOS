<?php

namespace App\Http\Controllers;

use App\Jobs\TrackDevocionalView;
use App\Models\Devocional;
use App\Models\DevocionalView;
use Illuminate\Http\Request;
use Jenssegers\Agent\Agent;
use Symfony\Component\HttpFoundation\IpUtils;

class DevocionalViewController extends Controller
{
    public function trackView(Request $request, $id)
    {
        abort_unless(Devocional::where('hidden', false)->whereKey($id)->exists(), 404);

        $rawIp = $request->ip();
        $agent = new Agent;
        $agent->setUserAgent($request->userAgent());

        // 1. DETERMINAR SI ES UNA IP DE TRABAJO (Tú o tu pareja)
        $ignoredIps = explode(',', config('services.analytics.work_ips'));
        $isWorkIp = in_array($rawIp, $ignoredIps);

        // 2. DEFINIR LA IP QUE SE GUARDARÁ EN BD
        // Si eres tú, guardamos la REAL. Si es otro, ANONIMIZAMOS con .0
        if ($isWorkIp) {
            $ipToSave = $rawIp;
        } else {
            $ipToSave = IpUtils::anonymize($rawIp);
        }

        // 3. REGLA ESPECIAL PARA TU EQUIPO (isWorkIp)
        if ($isWorkIp) {
            $alreadyExists = DevocionalView::where('devocional_id', $id)
                ->where('ip_address', $ipToSave)
                ->exists();

            if ($alreadyExists) {
                return response()->json(['status' => 'work_ip_already_tracked']);
            }
        }

        // 4. ANALÍTICA GENERAL (Filtro 1 hora para evitar duplicidad de logs rápida)
        $recentAnalytic = DevocionalView::where('devocional_id', $id)
            ->where('ip_address', $ipToSave)
            ->where('created_at', '>', now()->subHour())
            ->exists();

        if (! $recentAnalytic) {
            TrackDevocionalView::dispatch(
                $id,
                $ipToSave,
                $agent->browser().' '.$agent->version($agent->browser()),
                $agent->platform(),
                $isWorkIp,
            )->afterResponse();

            return response()->json([
                'status' => 'recorded',
                'is_work_log' => $isWorkIp,
                'ip_stored' => $ipToSave,
            ]);
        }

        return response()->json(['status' => 'throttled']);
    }

    public function acceptPrivacy(Request $request)
    {
        // La misma anonimización con la que se guardó el registro
        $anonIp = IpUtils::anonymize($request->ip());

        // Actualizamos el registro más reciente de esta IP que esté en false
        DevocionalView::where('ip_address', $anonIp)
            ->where('accepted_terms', false)
            ->update(['accepted_terms' => true]);

        return response()->json(['status' => 'consent_recorded']);
    }
}
