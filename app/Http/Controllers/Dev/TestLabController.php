<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Testing\CheckoutScenarios;
use Illuminate\Http\Request;

class TestLabController extends Controller
{
    public function index()
    {
        return view('dev.tests', [
            'scenarios' => collect(CheckoutScenarios::all())->groupBy('grupo', preserveKeys: true),
            'driver' => config('payments.driver'),
        ]);
    }

    public function run(Request $request, string $scenario, CheckoutScenarios $scenarios)
    {
        abort_unless(isset(CheckoutScenarios::all()[$scenario]), 404);

        return response()->json($scenarios->run($scenario, $request->boolean('manter')));
    }
}
