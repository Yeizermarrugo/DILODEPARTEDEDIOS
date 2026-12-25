<?php

namespace App\Http\Controllers;

use App\Models\Devocional;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function perPage(Request $request, int $default, int $max = 50): int
    {
        return max(1, min($max, $request->integer('per_page', $default)));
    }

    /** El contenido oculto (borradores y programados) solo lo puede previsualizar el admin. */
    protected function abortIfHiddenFromVisitor(Devocional $devocional): void
    {
        abort_if($devocional->hidden && ! auth()->user()?->is_admin, 404);
    }
}
