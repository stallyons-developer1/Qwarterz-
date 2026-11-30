<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Backgrounds;
use App\Support\Content;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Site content: affirmations, failure messages, profanity words, space backgrounds and music.
 */
class ContentController extends Controller
{
    public function index(): View
    {
        $lists = [];
        foreach (Content::LISTS as $key => $label) {
            $lists[$key] = ['label' => $label, 'items' => Content::get($key), 'custom' => Content::isCustom($key)];
        }

        $music = Content::get('music_track');

        return view('admin.content.index', [
            'lists' => $lists,
            'backgrounds' => Backgrounds::all(withHidden: true),
            'music' => $music ? [...$music, 'url' => Storage::disk('public')->url($music['path'])] : null,
        ]);
    }

    public function updateList(Request $request, string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, Content::LISTS), 404);
        $data = $request->validate(['items' => ['required', 'string', 'max:50000']]);

        $items = Content::lines($data['items'], lowercase: $key === 'profanity_words');
        if ($items === []) {
            return back()->with('error', 'The list needs at least one line.');
        }
        Content::put($key, $items);

        return back()->with('status', Content::LISTS[$key].' saved ('.count($items).').');
    }

    public function resetList(string $key): RedirectResponse
    {
        abort_unless(array_key_exists($key, Content::LISTS), 404);
        Content::reset($key);

        return back()->with('status', Content::LISTS[$key].' are back to the original list.');
    }

    public function storeBackground(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=1280,min_height=720'],
        ], [], ['image' => 'background image']);

        try {
            Backgrounds::store($data['image'], $data['name']);
        } catch (Throwable) {
            return back()->withErrors(['image' => 'We could not read that image. Try a JPG or PNG.']);
        }

        return back()->with('status', "Background “{$data['name']}” added.");
    }

    public function toggleBackground(string $key): RedirectResponse
    {
        $all = Backgrounds::all(withHidden: true);
        abort_unless(isset($all[$key]), 404);

        $hide = ! $all[$key]['hidden'];
        if ($hide && count(Backgrounds::keys()) <= 1) {
            return back()->with('error', 'At least one background has to stay on.');
        }
        Backgrounds::setHidden($key, $hide);

        return back()->with('status', $hide ? 'Background hidden.' : 'Background shown again.');
    }

    public function destroyBackground(string $key): RedirectResponse
    {
        $all = Backgrounds::all(withHidden: true);
        abort_unless(isset($all[$key]) && ! $all[$key]['builtIn'], 404);
        if (! $all[$key]['hidden'] && count(Backgrounds::keys()) <= 1) {
            return back()->with('error', 'At least one background has to stay on.');
        }
        Backgrounds::delete($key);

        return back()->with('status', 'Background deleted.');
    }

    public function storeMusic(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'music' => ['required', 'file', 'mimes:mp3,ogg,oga,m4a,wav', 'max:20480'],
        ], [], ['music' => 'music file']);

        $file = $data['music'];
        $path = $file->storeAs('music', Str::random(16).'.'.$file->guessExtension(), 'public');
        $this->deleteMusicFile();
        Content::put('music_track', ['path' => $path, 'name' => Str::limit($file->getClientOriginalName(), 80)]);

        return back()->with('status', 'Music uploaded. Players hear it instead of the generated music.');
    }

    public function destroyMusic(): RedirectResponse
    {
        $this->deleteMusicFile();
        Content::reset('music_track');

        return back()->with('status', 'Music removed. Players hear the generated music again.');
    }

    private function deleteMusicFile(): void
    {
        if ($old = Content::get('music_track')) {
            Storage::disk('public')->delete($old['path']);
        }
    }
}
