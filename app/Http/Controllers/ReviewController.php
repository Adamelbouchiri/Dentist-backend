<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** Public: approved reviews for the homepage. */
    public function index(Request $request)
    {
        $limit = min(max((int) $request->query('limit', 6), 1), 50);

        return Review::with(['user:id,name,avatar', 'appointment:id,service'])
            ->where('approved', true)
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (Review $r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'comment' => $r->comment,
                'service' => $r->appointment?->service,
                'created_at' => $r->created_at,
                'user' => [
                    'name' => self::shortName($r->user?->name),
                    'avatar' => $r->user?->avatar,
                ],
            ]);
    }

    /** "Sarah Miller" -> "Sarah M." for privacy. */
    private static function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);

        if (! $parts) {
            return 'Patient';
        }

        $first = array_shift($parts);
        $last = array_pop($parts);

        return $last ? $first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.' : $first;
    }
}
