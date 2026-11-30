<?php

namespace App\Http\Controllers;

use App\Support\Backgrounds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    /**
     * Saves sound + background settings to the player's account (sent by resources/js/settings.js).
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.background' => ['required', 'string', 'max:60'],
            'settings.muted' => ['required', 'boolean'],
            'settings.audio' => ['required', 'array'],
            'settings.audio.*' => ['array'],
            'settings.audio.*.on' => ['required', 'boolean'],
            'settings.audio.*.volume' => ['required', 'numeric', 'between:0,1'],
        ]);

        $audio = [];
        foreach (['music', 'sfx', 'voice'] as $channel) {
            $value = $data['settings']['audio'][$channel] ?? null;
            if ($value) {
                $audio[$channel] = ['on' => (bool) $value['on'], 'volume' => round((float) $value['volume'], 2)];
            }
        }

        // a background the admin has since hidden or removed falls back to random
        $background = $data['settings']['background'];
        if (! in_array($background, Backgrounds::keys(), true)) {
            $background = 'random';
        }

        $request->user()->forceFill(['settings' => [
            'background' => $background,
            'muted' => (bool) $data['settings']['muted'],
            'audio' => $audio,
        ]])->save();

        return response()->json(['saved' => true]);
    }
}
