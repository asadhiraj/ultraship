<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Account;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    /**
     * List all accounts.
     */
    public function index()
    {
        return response()->json(Account::orderBy('name')->get());
    }

    /**
     * Create a new account (createAccount mutation).
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:accounts,name',
            'type' => 'nullable|string|in:asset,liability,equity,revenue,expense',
            'currency' => 'nullable|string|size:3',
        ]);

        $account = Account::create([
            'name' => $request->name,
            'type' => $request->input('type', 'asset'),
            'currency' => strtoupper($request->input('currency', 'USD')),
        ]);

        return response()->json($account, 201);
    }

    /**
     * Show account details and balance (account(id) query).
     */
    public function show($id)
    {
        $account = Account::findOrFail($id);
        return response()->json([
            'id' => $account->id,
            'name' => $account->name,
            'type' => $account->type,
            'currency' => $account->currency,
            'balance_cents' => $account->balance_cents,
        ]);
    }
}
