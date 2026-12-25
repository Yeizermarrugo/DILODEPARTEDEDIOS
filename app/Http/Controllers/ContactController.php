<?php

namespace App\Http\Controllers;

use App\Mail\ContactFormMail;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class ContactController extends Controller
{
    private const MAX_MAILS_PER_DAY = 50;

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|max:150',
            'whatsapp' => 'nullable|string|max:20',
            'subject'  => 'required|string|max:150',
            'body'     => 'required|string|max:2000',
        ]);

        $msg = ContactMessage::create($data);

        // Tope diario: el formulario no puede agotar la cuota que usan los correos de recuperación.
        // El mensaje ya está guardado y se ve en el panel aunque no se avise.
        $canNotify = RateLimiter::attempt('contact-mail', self::MAX_MAILS_PER_DAY, fn () => true, 86400);

        if ($canNotify) {
            defer(fn () => Mail::to('dilodepartededios@gmail.com')->send(new ContactFormMail($msg)));
        } else {
            Log::warning('Tope diario de avisos de contacto alcanzado', ['mensaje' => $msg->id]);
        }

        return response()->json(['ok' => true]);
    }

    public function index(): JsonResponse
    {
        $messages = ContactMessage::latest()->paginate(20);
        return response()->json($messages);
    }

    public function markRead(int $id): JsonResponse
    {
        $msg = ContactMessage::findOrFail($id);
        if (!$msg->read_at) {
            $msg->update(['read_at' => now()]);
        }
        return response()->json(['ok' => true]);
    }

    public function archive(int $id): JsonResponse
    {
        $msg = ContactMessage::findOrFail($id);
        $msg->update(['archived_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function unreadCount(): JsonResponse
    {
        return response()->json(['count' => ContactMessage::unread()->count()]);
    }
}
