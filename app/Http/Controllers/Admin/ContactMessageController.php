<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\Request;

class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        return ContactMessage::query()
            ->when($request->query('status') === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest()
            ->paginate(20);
    }

    public function update(Request $request, ContactMessage $contactMessage)
    {
        $data = $request->validate(['read' => 'required|boolean']);

        $contactMessage->update(['read_at' => $data['read'] ? ($contactMessage->read_at ?? now()) : null]);

        return $contactMessage;
    }

    public function destroy(ContactMessage $contactMessage)
    {
        $contactMessage->delete();

        return response()->noContent();
    }
}
