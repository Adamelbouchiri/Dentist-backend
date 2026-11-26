<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Notifications\NewContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

class ContactController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|string|max:40',
            'message' => 'required|string|min:10|max:2000',
        ]);

        $message = ContactMessage::create($data);

        if ($to = config('services.clinic.notify_email')) {
            Notification::route('mail', $to)->notify(new NewContactMessage($message));
        }

        return response()->json(['message' => "Thanks — we'll be in touch shortly."], 201);
    }
}
