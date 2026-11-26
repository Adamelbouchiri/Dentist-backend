<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Stripe\StripeClient;

/**
 * Legacy flow, only used by the frontend if /appointments/checkout is unavailable.
 * Prefer checkout: it ties the payment to an appointment and is confirmed by webhook.
 */
class PaymentController extends Controller
{
    public function createIntent(Request $request)
    {
        // Only allow amounts that match a real, active service price (in cents).
        $validAmounts = Service::where('active', true)->pluck('price')->map(fn ($p) => $p * 100)->all();

        $data = $request->validate([
            'amount' => ['required', 'integer', Rule::in($validAmounts)],
        ]);

        $intent = (new StripeClient(config('services.stripe.secret')))->paymentIntents->create([
            'amount' => $data['amount'],
            'currency' => config('services.stripe.currency'),
            'automatic_payment_methods' => ['enabled' => true],
            'receipt_email' => $request->user()->email,
            'metadata' => ['user_id' => $request->user()->id, 'flow' => 'legacy'],
        ]);

        return response()->json(['clientSecret' => $intent->client_secret]);
    }
}
