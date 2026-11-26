<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    public function show(Request $request)
    {
        return $this->present($request->user());
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'email_reminders' => 'sometimes|boolean',
            'whatsapp_reminders' => 'sometimes|boolean',
        ]);

        $user = $request->user();
        $user->update($data);

        return $this->present($user);
    }

    private function present($user): array
    {
        return [
            'email_reminders' => (bool) ($user->email_reminders ?? true),
            'whatsapp_reminders' => (bool) ($user->whatsapp_reminders ?? false),
        ];
    }
}
