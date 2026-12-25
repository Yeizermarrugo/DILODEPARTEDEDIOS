<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Páginas con datos de una persona (panel, cuenta, recuperación, comprobante):
 * ni scripts de terceros ni copias guardadas en el navegador.
 */
class PrivatePage
{
    private const ROUTES = ['login', 'password.*', 'verification.*', 'payment.thanks'];

    public static function matches(Request $request): bool
    {
        return $request->user() !== null || $request->routeIs(...self::ROUTES);
    }
}
