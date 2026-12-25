<?php

namespace App\Http\Controllers;

use App\Models\Devocional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function perPage(Request $request, int $default, int $max = 50): int
    {
        return max(1, min($max, $request->integer('per_page', $default)));
    }

    /** The same id opens under three URLs: only the one of its section answers, the others redirect to it. */
    protected function redirectToOwnSection(Request $request, Devocional $devocional): ?RedirectResponse
    {
        return $request->is(ltrim($devocional->publicPath(), '/')) ? null : redirect($devocional->publicPath(), 301);
    }

    /** El contenido oculto (borradores y programados) solo lo puede previsualizar el admin. */
    protected function abortIfHiddenFromVisitor(Devocional $devocional): void
    {
        abort_if($devocional->hidden && ! auth()->user()?->is_admin, 404);
    }
}
