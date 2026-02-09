<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PriceAlert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PriceAlertController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'video_game_id' => ['required', 'integer'],
            'target_price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'max:8'],
            'region_code' => ['nullable', 'string', 'max:8'],
            'email' => ['nullable', 'email'],
        ]);

        if (! $request->user() && empty($data['email'])) {
            return back()->withErrors(['email' => 'Email is required for guest alerts.']);
        }

        PriceAlert::create([
            'user_id' => $request->user()?->id,
            'video_game_id' => $data['video_game_id'],
            'target_price' => $data['target_price'],
            'currency' => $data['currency'],
            'region_code' => $data['region_code'] ?? null,
            'email' => $data['email'] ?? null,
        ]);

        return back()->with('alert_created', true);
    }
}
