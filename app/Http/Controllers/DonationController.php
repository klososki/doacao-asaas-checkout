<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Rules\Cpf;
use App\Services\OrderService;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;

class DonationController extends Controller
{
    public const PRESETS_CENTS = [1000, 2500, 5000, 10000];

    public function show(Organization $organization)
    {
        abort_unless($organization->active, 404);

        return view('donations.show', [
            'organization' => $organization,
            'raised' => $organization->raisedCents(),
            'presets' => self::PRESETS_CENTS,
        ]);
    }

    public function store(Request $request, Organization $organization, OrderService $orders, PaymentService $payments)
    {
        abort_unless($organization->active, 404);
        $data = $request->validate([
            'amount' => ['required', 'regex:/^\d{1,5}([.,]\d{1,2})?$/'],
            'buyer_name' => ['required', 'string', 'min:3', 'max:120'],
            'buyer_email' => ['required', 'email', 'max:160'],
            'method' => ['required', 'in:pix,card'],
            'cpf' => ['required', new Cpf],
        ], ['amount.regex' => 'Informe um valor válido, por exemplo 25 ou 25,50.']);

        $cents = (int) round((float) str_replace(',', '.', $data['amount']) * 100);
        $order = $orders->createDonation($data, $organization, $cents);

        try {
            $payments->startCheckout($order, $data['method'], Cpf::digits($data['cpf']));
        } catch (PaymentGatewayException $e) {
            return back()->withInput($request->except('cpf'))->withErrors(['pagamento' => $e->getMessage()]);
        }

        return redirect()->route('orders.show', $order->public_id);
    }
}
