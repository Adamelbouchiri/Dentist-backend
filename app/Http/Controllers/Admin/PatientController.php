<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PatientNote;
use App\Models\User;
use Illuminate\Http\Request;

class PatientController extends Controller
{
    public function show(User $user)
    {
        return [
            'user' => $user,
            'second_registration' => $user->secondRegistration,
            'appointments' => $user->appointments()->with('review')->orderByDesc('date')->orderByDesc('time')->get(),
            'notes' => $user->notes()->with('author:id,name,avatar')->latest()->get(),
        ];
    }

    public function storeNote(Request $request, User $user)
    {
        $data = $request->validate(['body' => 'required|string|max:5000']);

        $note = $user->notes()->create([
            'body' => $data['body'],
            'author_id' => $request->user()->id,
        ]);

        return response()->json($note->load('author:id,name,avatar'), 201);
    }

    public function destroyNote(PatientNote $note)
    {
        $note->delete();

        return response()->noContent();
    }
}
