<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        return Review::with(['user:id,name,email,avatar', 'appointment'])
            ->when($request->query('status') === 'pending', fn ($q) => $q->where('approved', false))
            ->when($request->query('status') === 'approved', fn ($q) => $q->where('approved', true))
            ->latest()
            ->paginate(20);
    }

    public function update(Request $request, Review $review)
    {
        $data = $request->validate(['approved' => 'required|boolean']);

        $review->update($data);

        return $review->load(['user:id,name,email,avatar', 'appointment']);
    }

    public function destroy(Review $review)
    {
        $review->delete();

        return response()->noContent();
    }
}
