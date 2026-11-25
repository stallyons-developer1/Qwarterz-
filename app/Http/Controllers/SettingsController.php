<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    /**
     * Saves sound + background settings to the player's account (sent by resources/js/settings.js).
     */
    public function update(Request $request): JsonResponse
    {
        $backgrounds = array_keys(config('qwarterz.backgrounds'));

        $data = $request->validate([
            'settings' => ['required', 'array'],
            'settings.background' => ['required', 'string', Rule::in(['random', ...$backgrounds])],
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

        $request->user()->forceFill(['settings' => [
            'background' => $data['settings']['background'],
            'muted' => (bool) $data['settings']['muted'],
            'audio' => $audio,
        ]])->save();

        return response()->json(['saved' => true]);
    }
}
