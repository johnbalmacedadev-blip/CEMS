<?php

namespace App\Http\Controllers;

use App\Models\GoogleSheetAccount;
use App\Models\LiveSheetSync;
use App\Models\ReleaseSyncSource;
use App\Support\LiveReleaseSheetSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class LiveSheetSyncController extends Controller
{
    public function index()
    {
        return redirect()->route('settings.import-data');
    }

    public function googleRedirect(Request $request)
    {
        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        $query = http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email https://www.googleapis.com/auth/drive.readonly',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function googleCallback(Request $request)
    {
        if ($request->filled('error')) {
            return redirect()->route('settings.import-data')->with('error', 'Google sign-in was cancelled.');
        }
        if (! is_string($request->query('state')) || $request->query('state') !== $request->session()->pull('google_oauth_state')) {
            return redirect()->route('settings.import-data')->with('error', 'Google sign-in could not be verified. Try Connect Google again.');
        }

        $token = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'code' => $request->query('code'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => config('services.google.redirect'),
        ]);
        $access = (string) $token->json('access_token');
        if ($access === '') {
            return redirect()->route('settings.import-data')->with('error', 'Google did not return a sign-in token. Try Connect Google again.');
        }

        $profile = Http::withToken($access)->timeout(30)->get('https://www.googleapis.com/oauth2/v2/userinfo');
        $email = strtolower(trim((string) $profile->json('email')));
        if ($email === '') {
            return redirect()->route('settings.import-data')->with('error', 'Google did not share an email address.');
        }

        $existing = GoogleSheetAccount::query()->where('user_id', $request->user()->id)->first();
        $refresh = (string) $token->json('refresh_token');
        if ($refresh === '' && ! $existing) {
            return redirect()->route('settings.import-data')->with('error', 'Google did not grant offline access. Connect Google again and accept the permission.');
        }
        GoogleSheetAccount::query()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'email' => $email,
                'refresh_token' => $refresh !== '' ? $refresh : ($existing->refresh_token ?? ''),
            ]
        );

        return redirect()
            ->route('settings.import-data')
            ->with('success', 'Connected '.$email.'. Save the spreadsheet, then select it and click Sync.');
    }

    public function googleDisconnect(Request $request)
    {
        GoogleSheetAccount::query()->where('user_id', $request->user()->id)->delete();

        return redirect()->route('settings.import-data')->with('success', 'Disconnected the Google account.');
    }

    public function storeSource(Request $request, LiveReleaseSheetSync $service)
    {
        $data = $request->validate([
            'source_type' => ['required', 'in:google,upload,public'],
            'name' => ['nullable', 'string', 'max:150'],
            'spreadsheet' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:xlsx,xls', 'max:51200'],
        ]);

        $type = $data['source_type'];
        $name = trim((string) ($data['name'] ?? ''));

        try {
            if ($type === 'upload') {
                if (! $request->hasFile('file')) {
                    throw new RuntimeException('Choose an Excel file to upload.');
                }
                $file = $request->file('file');
                $stored = $file->store('release-sync-sources');
                $source = ReleaseSyncSource::query()->create([
                    'user_id' => $request->user()->id,
                    'name' => $name !== '' ? $name : $file->getClientOriginalName(),
                    'source_type' => 'upload',
                    'stored_path' => $stored,
                    'original_filename' => $file->getClientOriginalName(),
                ]);
            } else {
                if (trim((string) ($data['spreadsheet'] ?? '')) === '') {
                    throw new RuntimeException('Paste the Google spreadsheet link.');
                }
                if ($type === 'google' && ! GoogleSheetAccount::query()->where('user_id', $request->user()->id)->exists()) {
                    throw new RuntimeException('Connect Google before saving a private spreadsheet.');
                }
                $sheetId = $service->normalizeId($data['spreadsheet']);
                $source = ReleaseSyncSource::query()->create([
                    'user_id' => $request->user()->id,
                    'name' => $name !== '' ? $name : 'Google Sheet',
                    'source_type' => $type,
                    'spreadsheet_id' => $sheetId,
                    'spreadsheet_url' => $service->editUrl($sheetId),
                ]);
            }
        } catch (RuntimeException $e) {
            return redirect()->route('settings.import-data')->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('settings.import-data')
            ->with('success', 'Saved '.$source->name.'. Select it below and click Sync.');
    }

    public function destroySource(ReleaseSyncSource $source)
    {
        if ($source->stored_path) {
            Storage::delete($source->stored_path);
        }
        $source->delete();

        return redirect()->route('settings.import-data')->with('success', 'Removed the saved source.');
    }

    public function sync(Request $request, LiveReleaseSheetSync $service)
    {
        $data = $request->validate([
            'source_id' => ['required', 'integer', 'exists:release_sync_sources,id'],
        ]);
        $source = ReleaseSyncSource::query()->findOrFail($data['source_id']);

        try {
            if ($source->source_type === 'upload') {
                $path = storage_path('app/'.$source->stored_path);
                if (! is_file($path)) {
                    throw new RuntimeException('The uploaded file is missing. Save it again.');
                }
                $result = $service->syncFile($source->trackingKey(), $path, $source->name, null, $request->user());
            } elseif ($source->source_type === 'public') {
                $result = $service->syncPublic((string) $source->spreadsheet_id, $request->user());
            } else {
                $result = $service->sync((string) $source->spreadsheet_id, $request->user(), $source->spreadsheet_url);
            }
        } catch (RuntimeException $e) {
            return redirect()
                ->route('settings.import-data')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        $sync = $result['sync'];
        $message = $result['name'].': added '.$sync->added_count
            .', updated '.$sync->updated_count
            .', removed '.$sync->removed_count.'.';

        return redirect()
            ->route('settings.import-data')
            ->with('success', $message);
    }

    public function revert(Request $request, LiveSheetSync $sync, LiveReleaseSheetSync $service)
    {
        try {
            if (str_starts_with((string) $sync->spreadsheet_id, 'feed:')) {
                app(\App\Support\AvailableSheetSync::class)->revert($sync, $request->user());

                return redirect()
                    ->to(route('settings.import-data').'#available-sync')
                    ->with('success', 'Reverted that sync of '.$sync->spreadsheet_name.'. Automatic sync for this tab was turned off so it does not apply the same changes again.');
            }
            $service->revert($sync, $request->user());
        } catch (RuntimeException $e) {
            return redirect()
                ->route('settings.import-data')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('settings.import-data')
            ->with('success', 'Reverted the last sync for '.($sync->spreadsheet_name ?: 'the spreadsheet').'.');
    }
}
