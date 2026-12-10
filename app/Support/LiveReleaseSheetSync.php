<?php

namespace App\Support;

use App\Models\BranchLocation;
use App\Models\GoogleSheetAccount;
use App\Models\LiveReleaseSource;
use App\Models\LiveSheetSync;
use App\Models\Make;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Models\VehicleStatusDetail;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class LiveReleaseSheetSync
{
    public const DEFAULT_SPREADSHEET_ID = '1Ljw-emChEOEfeQdFRSNM3ytnatR63DAMck9Vl13oRe8';

    /**
     * @return array{sync: LiveSheetSync, name: string}
     */
    public function sync(string $spreadsheetId, ?User $user = null, ?string $sourceUrl = null): array
    {
        $spreadsheetId = $this->normalizeId($spreadsheetId);
        $download = $this->download($spreadsheetId, $user);

        return $this->syncFile(
            $spreadsheetId,
            $download['path'],
            $download['name'] ?: 'Google Sheet '.$spreadsheetId,
            $sourceUrl ?: $this->editUrl($spreadsheetId),
            $user
        );
    }

    public function syncPublic(string $spreadsheetId, ?User $user = null): array
    {
        $spreadsheetId = $this->normalizeId($spreadsheetId);
        $download = $this->downloadPublic($spreadsheetId);

        return $this->syncFile(
            $spreadsheetId,
            $download['path'],
            $download['name'] ?: 'Google Sheet '.$spreadsheetId,
            $this->editUrl($spreadsheetId),
            $user
        );
    }

    /**
     * @return array{sync: LiveSheetSync, name: string}
     */
    public function syncFile(string $trackingKey, string $path, string $name, ?string $sourceUrl, ?User $user = null): array
    {
        $spreadsheetId = $trackingKey;
        $rows = $this->readReleaseRows($path);
        if ($rows === []) {
            throw new RuntimeException('No released units were found. The file needs a FLAGSHIP RELEASED or ANNEX RELEASED tab with plate numbers.');
        }
        $byPlate = [];
        foreach (Vehicle::query()->get() as $vehicle) {
            $key = $this->normalizePlate($vehicle->plate_number);
            if ($key !== '') {
                $byPlate[$key] = $vehicle;
            }
        }
        $branches = [];
        foreach (BranchLocation::query()->get(['id', 'name']) as $branch) {
            $branches[strtolower($branch->name)] = $branch->id;
        }

        $changes = [];
        $added = 0;
        $updated = 0;
        $removed = 0;
        $seen = [];

        DB::transaction(function () use (
            $rows,
            $spreadsheetId,
            &$byPlate,
            $branches,
            &$changes,
            &$added,
            &$updated,
            &$removed,
            &$seen
        ) {
            foreach ($rows as $row) {
                $plate = $row['plate_number'];
                $seen[$plate] = true;
                $vehicle = $byPlate[$plate] ?? null;
                $source = LiveReleaseSource::query()->firstOrNew([
                    'spreadsheet_id' => $spreadsheetId,
                    'plate_number' => $plate,
                ]);
                $before = $vehicle ? $this->snapshot($vehicle) : null;

                if (! $vehicle) {
                    $vehicle = $this->createVehicle($row, $branches);
                    $byPlate[$plate] = $vehicle;
                    $source->fill([
                        'vehicle_id' => $vehicle->id,
                        'created_by_sync' => true,
                        'status_before' => null,
                        'removed_at' => null,
                    ])->save();
                    $changes[] = [
                        'action' => 'created',
                        'plate' => $plate,
                        'vehicle_id' => $vehicle->id,
                        'label' => trim($row['year'].' '.$row['make'].' '.$row['model']),
                        'before' => null,
                        'after' => $this->snapshot($vehicle),
                    ];
                    $added++;
                    continue;
                }

                if (! $source->exists) {
                    $source->status_before = $vehicle->status;
                    $source->created_by_sync = false;
                }
                $this->applyRow($vehicle, $row, $branches);
                $source->fill([
                    'vehicle_id' => $vehicle->id,
                    'removed_at' => null,
                ])->save();
                $after = $this->snapshot($vehicle);
                if ($before !== $after) {
                    $changes[] = [
                        'action' => 'updated',
                        'plate' => $plate,
                        'vehicle_id' => $vehicle->id,
                        'label' => trim(($after['vehicle']['year'] ?? '').' '.($after['vehicle']['make'] ?? '').' '.($after['vehicle']['model'] ?? '')),
                        'before' => $before,
                        'after' => $after,
                    ];
                    $updated++;
                }
            }

            $tracked = LiveReleaseSource::query()
                ->where('spreadsheet_id', $spreadsheetId)
                ->whereNull('removed_at')
                ->get();
            foreach ($tracked as $source) {
                if (isset($seen[$source->plate_number])) {
                    continue;
                }
                $vehicle = $source->vehicle_id ? Vehicle::query()->find($source->vehicle_id) : null;
                if (! $vehicle) {
                    $vehicle = Vehicle::query()->where('plate_number', $source->plate_number)->first();
                }
                if (! $vehicle) {
                    $source->removed_at = now();
                    $source->save();
                    continue;
                }
                $before = $this->snapshot($vehicle);
                if ($source->created_by_sync) {
                    $this->deleteVehicle($vehicle);
                    unset($byPlate[$source->plate_number]);
                } elseif ($source->status_before && $source->status_before !== 'Released') {
                    $vehicle->status = $source->status_before;
                    $vehicle->save();
                    $detail = VehicleStatusDetail::query()->where('plate_number', $vehicle->plate_number)->first();
                    if ($detail) {
                        $detail->sale_status = $source->status_before;
                        $detail->save();
                    }
                }
                $source->removed_at = now();
                $source->save();
                $changes[] = [
                    'action' => 'removed',
                    'plate' => $source->plate_number,
                    'vehicle_id' => $source->created_by_sync ? null : $vehicle->id,
                    'label' => trim(($before['vehicle']['year'] ?? '').' '.($before['vehicle']['make'] ?? '').' '.($before['vehicle']['model'] ?? '')),
                    'created_by_sync' => (bool) $source->created_by_sync,
                    'before' => $before,
                    'after' => $source->created_by_sync ? null : $this->snapshot($vehicle->fresh() ?: $vehicle),
                ];
                $removed++;
            }
        });

        $sync = LiveSheetSync::query()->create([
            'user_id' => $user?->id,
            'spreadsheet_id' => $spreadsheetId,
            'spreadsheet_name' => $name,
            'spreadsheet_url' => $sourceUrl ?: (str_starts_with($spreadsheetId, 'upload-') ? null : $this->editUrl($spreadsheetId)),
            'added_count' => $added,
            'updated_count' => $updated,
            'removed_count' => $removed,
            'changes' => $changes,
        ]);

        return ['sync' => $sync, 'name' => $name];
    }

    public function revert(LiveSheetSync $sync, ?User $user = null): void
    {
        $newer = LiveSheetSync::query()
            ->where('spreadsheet_id', $sync->spreadsheet_id)
            ->whereNull('reverted_at')
            ->where('id', '>', $sync->id)
            ->exists();
        if ($newer) {
            throw new RuntimeException('Revert the newest sync first. Later syncs were applied on top of this one.');
        }
        if ($sync->reverted_at) {
            throw new RuntimeException('This sync was already reverted.');
        }

        DB::transaction(function () use ($sync, $user) {
            foreach (array_reverse($sync->changes ?? []) as $change) {
                $action = $change['action'] ?? '';
                if ($action === 'created') {
                    $vehicle = Vehicle::query()->find($change['vehicle_id'] ?? 0);
                    if ($vehicle && $this->normalizePlate($vehicle->plate_number) === ($change['plate'] ?? '')) {
                        $this->deleteVehicle($vehicle);
                    }
                    LiveReleaseSource::query()
                        ->where('spreadsheet_id', $sync->spreadsheet_id)
                        ->where('plate_number', $change['plate'] ?? '')
                        ->delete();
                    continue;
                }
                $before = $change['before'] ?? null;
                if (! is_array($before)) {
                    continue;
                }
                $vehicle = $this->restoreSnapshot($before, $change['plate'] ?? '');
                if ($action === 'removed') {
                    LiveReleaseSource::query()
                        ->where('spreadsheet_id', $sync->spreadsheet_id)
                        ->where('plate_number', $change['plate'] ?? '')
                        ->update([
                            'vehicle_id' => $vehicle?->id,
                            'removed_at' => null,
                        ]);
                }
            }
            $sync->reverted_at = now();
            $sync->reverted_by = $user?->id;
            $sync->save();
        });
    }

    public function normalizeId(string $value): string
    {
        $value = trim($value);
        if (preg_match('~/spreadsheets/d/([a-zA-Z0-9-_]+)~', $value, $match)) {
            return $match[1];
        }
        if (! preg_match('/^[a-zA-Z0-9-_]+$/', $value)) {
            throw new RuntimeException('Paste a Google Sheets link or the spreadsheet id.');
        }

        return $value;
    }

    public function editUrl(string $spreadsheetId): string
    {
        return 'https://docs.google.com/spreadsheets/d/'.$spreadsheetId.'/edit';
    }

    /**
     * @return array{path: string, name: string}
     */
    private function downloadPublic(string $spreadsheetId): array
    {
        $url = 'https://docs.google.com/spreadsheets/d/'.$spreadsheetId.'/export?format=xlsx';
        $response = Http::withHeaders(['User-Agent' => 'CarEmpireLiveSheet'])
            ->timeout(120)
            ->withOptions(['allow_redirects' => true])
            ->get($url);

        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('This link is not public. Use Connect Google for a private sheet, or set the spreadsheet to anyone with the link can view.');
        }
        if (! $response->successful()) {
            throw new RuntimeException('Could not download the public spreadsheet (HTTP '.$response->status().').');
        }

        $body = $response->body();
        if (! str_starts_with($body, 'PK')) {
            throw new RuntimeException('Google did not return a spreadsheet file. The link needs to be public, or connect the Google account that can open it.');
        }

        $directory = storage_path('app/live-sheet-syncs');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $path = $directory.DIRECTORY_SEPARATOR.$spreadsheetId.'-'.now()->format('YmdHis').'.xlsx';
        file_put_contents($path, $body);

        $name = 'Google Sheet';
        $disposition = (string) $response->header('Content-Disposition');
        if (preg_match("/filename\\*=UTF-8''([^;]+)/i", $disposition, $match)) {
            $name = urldecode($match[1]);
        } elseif (preg_match('/filename=\"?([^\";]+)\"?/i', $disposition, $match)) {
            $name = $match[1];
        }

        return ['path' => $path, 'name' => trim($name, "\" \t")];
    }

    /**
     * @return array{path: string, name: string}
     */
    private function download(string $spreadsheetId, ?User $user): array
    {
        $account = $user
            ? GoogleSheetAccount::query()->where('user_id', $user->id)->first()
            : null;
        if (! $account) {
            throw new RuntimeException('Connect your Google account on the Live spreadsheet page. The sheet stays private and is read with that email.');
        }

        $token = $this->accessToken($account);
        $export = 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($spreadsheetId)
            .'/export?mimeType='.rawurlencode('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response = Http::withToken($token)->timeout(120)->get($export);

        if (! $response->successful()) {
            $detail = (string) ($response->json('error.message') ?? '');
            if (str_contains($detail, 'has not been used') || str_contains($detail, 'it is disabled')) {
                throw new RuntimeException('Google Drive API is not turned on for the app credentials. Enable the Drive API in that Google Cloud project, then refresh again.');
            }
            if ($response->status() === 401) {
                throw new RuntimeException('Google rejected the saved sign-in for '.$account->email.'. Connect Google again.');
            }
            if ($response->status() === 403 || $response->status() === 404) {
                throw new RuntimeException($account->email.' cannot open this spreadsheet. Sign in with the Google email that already has access.');
            }
            throw new RuntimeException('Could not download the spreadsheet (HTTP '.$response->status().').');
        }

        $body = $response->body();
        if (! str_starts_with($body, "PK")) {
            throw new RuntimeException('Google did not return a spreadsheet file for '.$account->email.'.');
        }

        $meta = Http::withToken($token)
            ->timeout(30)
            ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($spreadsheetId), [
                'fields' => 'name',
            ]);
        $driveName = $meta->successful() ? trim((string) $meta->json('name')) : '';

        $directory = storage_path('app/live-sheet-syncs');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $path = $directory.DIRECTORY_SEPARATOR.$spreadsheetId.'-'.now()->format('YmdHis').'.xlsx';
        file_put_contents($path, $body);

        $name = $driveName !== '' ? $driveName : 'Google Sheet';
        $disposition = (string) $response->header('Content-Disposition');
        if ($driveName === '' && preg_match("/filename\\*=UTF-8''([^;]+)/i", $disposition, $match)) {
            $name = urldecode($match[1]);
        } elseif ($driveName === '' && preg_match('/filename=\"?([^\";]+)\"?/i', $disposition, $match)) {
            $name = $match[1];
        }

        return ['path' => $path, 'name' => trim($name, "\" \t")];
    }

    private function accessToken(GoogleSheetAccount $account): string
    {
        $clientId = (string) config('services.google.client_id');
        $clientSecret = (string) config('services.google.client_secret');
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException('Google sign-in is not configured on this server.');
        }

        $response = Http::asForm()->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        $token = (string) $response->json('access_token');
        if ($token === '') {
            throw new RuntimeException('The saved Google sign-in for '.$account->email.' expired. Connect Google again.');
        }

        return $token;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readReleaseRows(string $path): array
    {
        set_time_limit(300);
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $parsed = [];
        foreach ($book->getWorksheetIterator() as $sheet) {
            $branch = $this->releaseBranch($sheet->getTitle());
            if ($branch === null) {
                continue;
            }
            $grid = $sheet->toArray(null, true, true, false);
            if ($grid === []) {
                continue;
            }
            $headerRow = 0;
            $scan = min(20, count($grid));
            for ($r = 0; $r < $scan; $r++) {
                foreach ($grid[$r] as $value) {
                    if (str_contains($this->header($value), 'PLATE')) {
                        $headerRow = $r;
                        break 2;
                    }
                }
            }
            $headers = [];
            foreach ($grid[$headerRow] as $index => $value) {
                $key = $this->header($value);
                if ($key !== '' && ! isset($headers[$key])) {
                    $headers[$key] = $index;
                }
            }
            $find = function (string ...$needles) use ($headers): ?int {
                foreach ($needles as $needle) {
                    foreach ($headers as $key => $index) {
                        if (str_contains($key, $needle)) {
                            return $index;
                        }
                    }
                }

                return null;
            };
            $plateCol = $find('PLATE NUMBER', 'PLATE') ?? 15;
            for ($i = $headerRow + 1, $count = count($grid); $i < $count; $i++) {
                $row = $grid[$i];
                $plate = $this->normalizePlate($row[$plateCol] ?? '');
                if (! preg_match('/^[A-Z0-9]{4,10}$/', $plate)) {
                    continue;
                }
                $release = $this->dateValue($row[$find('FORMATTED RELEASE DATE', 'RELEASE DATE') ?? -1] ?? null);
                $sale = $this->dateValue($row[$find('FORMATTED SALE DATE', 'SALE DATE') ?? -1] ?? null);
                $purchaseDate = $this->dateValue($row[$find('FORMATTED PURCHASE DATE', 'PURCHASE DATE') ?? -1] ?? null);
                $purchase = $this->number($row[0] ?? null);
                if ($purchase === null) {
                    $purchase = $this->number($row[$find('PURCHASE PRICE') ?? -1] ?? null);
                }
                $item = [
                    'plate_number' => $plate,
                    'branch' => $branch,
                    'year' => $this->yearValue($row[$find('YEAR') ?? 8] ?? null) ?? 2000,
                    'make' => trim((string) ($row[$find('MAKE') ?? 9] ?? 'Unknown')) ?: 'Unknown',
                    'model' => trim((string) ($row[$find('MODEL') ?? 10] ?? 'Unknown')) ?: 'Unknown',
                    'variant' => $this->text($row[$find('VARIANT') ?? -1] ?? null),
                    'transmission' => (string) ($row[$find('TRANSMISSION') ?? -1] ?? ''),
                    'fuel_type' => (string) ($row[$find('FUEL') ?? -1] ?? ''),
                    'kilometers' => (int) ($this->number($row[$find('KILOMETER') ?? -1] ?? null) ?? 0),
                    'colour' => $this->text($row[$find('COLOR', 'COLOUR') ?? -1] ?? null),
                    'with_tools' => $this->yes($row[$find('WITH TOOLS') ?? -1] ?? null),
                    'with_matting' => $this->yes($row[$find('WITH MATTING') ?? -1] ?? null),
                    'with_spare_tire' => $this->yes($row[$find('WITH SPARE') ?? -1] ?? null),
                    'purchase_price' => $purchase ?? 0,
                    'purchased_from' => $this->text($row[$find('PURCHASED FROM') ?? -1] ?? null),
                    'purchase_date' => $purchaseDate ?: $release ?: $sale,
                    'spare_key' => $this->yes($row[$find('SPARE KEY') ?? -1] ?? null),
                    'posted_price' => $this->number($row[$find('POSTED - PRICE', 'POSTED PRICE') ?? -1] ?? null) ?? 0,
                    'sales_price' => $this->number($row[$find('SALES PRICE', 'SALE PRICE') ?? -1] ?? null) ?? 0,
                    'sale_date' => $sale,
                    'release_date' => $release ?: $sale,
                    'showroom' => $this->text($row[$find('SHOWROOM') ?? -1] ?? null) ?: $branch,
                    'sales_person_reserved' => $this->text($row[$find('SALES PERSON') ?? -1] ?? null),
                    'agent_cost' => $this->number($row[$find('AGENT COST') ?? -1] ?? null) ?? 0,
                    'finance_revenue_1' => $this->number($row[$find('FINANCE REVENUE 1') ?? -1] ?? null) ?? 0,
                    'finance_revenue_2' => $this->number($row[$find('FINANCE REVENUE 2') ?? -1] ?? null) ?? 0,
                    'transfer_cost' => $this->number($row[$find('TRANSFER COST', 'TRANSFER') ?? -1] ?? null) ?? 0,
                    'total_costs' => $this->number($row[1] ?? null),
                    'total_revenue' => $this->number($row[2] ?? null),
                    'total_profit' => $this->number($row[3] ?? null),
                    'customer_first_name' => $this->text($row[$find('CUSTOMER FIRST') ?? -1] ?? null),
                    'customer_last_name' => $this->text($row[$find('CUSTOMER LAST') ?? -1] ?? null),
                    'customer_gender' => $this->text($row[$find('GENDER') ?? -1] ?? null),
                    'customer_location' => $this->text($row[$find('CUSTOMER LOCATION') ?? -1] ?? null),
                    'customer_purpose' => $this->text($row[$find('PURPOSE') ?? -1] ?? null),
                ];
                $previous = $parsed[$plate] ?? null;
                if ($previous === null || (string) ($item['release_date'] ?? '') >= (string) ($previous['release_date'] ?? '')) {
                    $parsed[$plate] = $item;
                }
            }
        }
        $book->disconnectWorksheets();

        return array_values($parsed);
    }

    private function releaseBranch(string $title): ?string
    {
        $name = strtoupper(preg_replace('/[\s\-]+/', ' ', $title) ?? '');
        if (! str_contains($name, 'RELEASED')) {
            return null;
        }
        if (str_contains($name, 'FLAGSHIP')) {
            return 'Flagship';
        }
        if (str_contains($name, 'ANNEX')) {
            return 'Annex';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $branches
     */
    private function createVehicle(array $row, array $branches): Vehicle
    {
        [$makeId, $makeName] = $this->resolveMake((string) $row['make']);
        [$modelId, $modelName] = $this->resolveModel($makeId, (string) $row['model']);
        $vehicle = Vehicle::create([
            'year' => (int) $row['year'],
            'make_id' => $makeId,
            'model_id' => $modelId,
            'make' => $makeName,
            'model' => $modelName,
            'variant' => $row['variant'],
            'transmission' => $this->mapTransmission($row['transmission']),
            'fuel_type' => $this->mapFuel($row['fuel_type']),
            'kilometers' => (int) $row['kilometers'],
            'plate_number' => $row['plate_number'],
            'colour' => $row['colour'] ?: 'N/A',
            'with_tools' => (bool) $row['with_tools'],
            'with_matting' => (bool) $row['with_matting'],
            'with_spare_tire' => (bool) $row['with_spare_tire'],
            'purchase_price' => (float) $row['purchase_price'],
            'total_costs' => $row['total_costs'],
            'total_revenue' => $row['total_revenue'],
            'total_profit' => $row['total_profit'],
            'posted_price' => (float) $row['posted_price'],
            'sold_price' => (float) $row['sales_price'],
            'purchased_from' => $row['purchased_from'] ?: 'N/A',
            'purchase_date' => $row['purchase_date'] ?: now()->toDateString(),
            'spare_key' => (bool) $row['spare_key'],
            'status' => 'Released',
            'branch_location_id' => $branches[strtolower($row['branch'])] ?? null,
        ]);
        $this->saveStatus($vehicle, $row);

        return $vehicle;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $branches
     */
    private function applyRow(Vehicle $vehicle, array $row, array $branches): void
    {
        [$makeId, $makeName] = $this->resolveMake((string) $row['make']);
        [$modelId, $modelName] = $this->resolveModel($makeId, (string) $row['model']);
        $vehicle->fill([
            'year' => (int) $row['year'],
            'make_id' => $makeId,
            'model_id' => $modelId,
            'make' => $makeName,
            'model' => $modelName,
            'variant' => $row['variant'],
            'transmission' => $this->mapTransmission($row['transmission']),
            'fuel_type' => $this->mapFuel($row['fuel_type']),
            'kilometers' => (int) $row['kilometers'],
            'colour' => $row['colour'] ?: $vehicle->colour,
            'purchase_price' => (float) $row['purchase_price'],
            'posted_price' => (float) $row['posted_price'],
            'sold_price' => (float) $row['sales_price'],
            'purchased_from' => $row['purchased_from'] ?: $vehicle->purchased_from,
            'purchase_date' => $row['purchase_date'] ?: $vehicle->purchase_date,
            'status' => 'Released',
            'branch_location_id' => $branches[strtolower($row['branch'])] ?? $vehicle->branch_location_id,
        ]);
        foreach (['total_costs', 'total_revenue', 'total_profit'] as $money) {
            if ($row[$money] !== null) {
                $vehicle->{$money} = $row[$money];
            }
        }
        $vehicle->save();
        $this->saveStatus($vehicle, $row);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function saveStatus(Vehicle $vehicle, array $row): void
    {
        VehicleStatusDetail::updateOrCreate(
            ['plate_number' => $vehicle->plate_number],
            [
                'showroom' => $row['showroom'] ?: $row['branch'],
                'sale_date' => $row['sale_date'],
                'sales_price' => (float) $row['sales_price'],
                'sales_person_reserved' => $row['sales_person_reserved'],
                'agent_cost' => (float) $row['agent_cost'],
                'finance_revenue_1' => (float) $row['finance_revenue_1'],
                'finance_revenue_2' => (float) $row['finance_revenue_2'],
                'sale_status' => 'Released',
                'transfer_cost' => (float) $row['transfer_cost'],
                'release_date' => $row['release_date'],
                'customer_first_name' => $row['customer_first_name'],
                'customer_last_name' => $row['customer_last_name'],
                'customer_gender' => $this->mapGender($row['customer_gender']),
                'customer_location' => $row['customer_location'],
                'customer_purpose' => $row['customer_purpose'],
            ]
        );
    }

    /**
     * @return array{vehicle: array<string, mixed>, status_detail: array<string, mixed>|null}
     */
    private function snapshot(Vehicle $vehicle): array
    {
        $vehicle->refresh();
        $detail = VehicleStatusDetail::query()->where('plate_number', $vehicle->plate_number)->first();
        $vehicleFields = [
            'year', 'make_id', 'model_id', 'make', 'model', 'variant', 'transmission', 'fuel_type',
            'kilometers', 'plate_number', 'colour', 'purchase_price', 'total_costs', 'total_revenue',
            'total_profit', 'posted_price', 'sold_price', 'purchased_from', 'purchase_date', 'status',
            'branch_location_id',
        ];
        $detailFields = [
            'showroom', 'sale_date', 'sales_price', 'sales_person_reserved', 'agent_cost',
            'finance_revenue_1', 'finance_revenue_2', 'sale_status', 'transfer_cost', 'release_date',
            'customer_first_name', 'customer_last_name', 'customer_gender', 'customer_location', 'customer_purpose',
        ];
        $vehicleData = [];
        foreach ($vehicleFields as $field) {
            $value = $vehicle->getAttribute($field);
            $vehicleData[$field] = $value instanceof Carbon ? $value->toDateString() : $value;
        }
        $detailData = null;
        if ($detail) {
            $detailData = [];
            foreach ($detailFields as $field) {
                $value = $detail->getAttribute($field);
                $detailData[$field] = $value instanceof Carbon ? $value->toDateString() : $value;
            }
        }

        return ['vehicle' => $vehicleData, 'status_detail' => $detailData];
    }

    /**
     * @param  array{vehicle: array<string, mixed>, status_detail: array<string, mixed>|null}  $snapshot
     */
    private function restoreSnapshot(array $snapshot, string $plate): ?Vehicle
    {
        $data = $snapshot['vehicle'] ?? [];
        $vehicle = Vehicle::query()->where('plate_number', $data['plate_number'] ?? $plate)->first();
        if (! $vehicle && ! empty($data)) {
            $vehicle = new Vehicle();
        }
        if (! $vehicle) {
            return null;
        }
        $vehicle->fill($data);
        $vehicle->save();
        $detailData = $snapshot['status_detail'] ?? null;
        if (is_array($detailData)) {
            VehicleStatusDetail::updateOrCreate(
                ['plate_number' => $vehicle->plate_number],
                $detailData
            );
        }

        return $vehicle;
    }

    private function deleteVehicle(Vehicle $vehicle): void
    {
        VehicleStatusDetail::query()->where('plate_number', $vehicle->plate_number)->delete();
        $vehicle->delete();
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function resolveMake(string $name): array
    {
        $key = strtoupper(trim($name));
        if ($key === '') {
            $key = 'UNKNOWN';
            $name = 'Unknown';
        }
        $make = Make::query()->whereRaw('UPPER(name) = ?', [$key])->first();
        if (! $make) {
            $make = new Make(['name' => ucwords(strtolower($name)), 'is_active' => true]);
            $make->id = ((int) Make::query()->max('id')) + 1;
            $make->incrementing = false;
            $make->save();
        }

        return [$make->id, $make->name];
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function resolveModel(int $makeId, string $name): array
    {
        $clean = trim($name) === '' ? 'Unknown' : trim($name);
        $model = VehicleModel::query()
            ->where('make_id', $makeId)
            ->whereRaw('UPPER(name) = ?', [strtoupper($clean)])
            ->first();
        if (! $model) {
            $model = new VehicleModel([
                'make_id' => $makeId,
                'name' => ucwords(strtolower($clean)),
                'is_active' => true,
            ]);
            $model->id = ((int) VehicleModel::query()->max('id')) + 1;
            $model->incrementing = false;
            $model->save();
        }

        return [$model->id, $model->name];
    }

    private function mapTransmission(?string $value): string
    {
        return str_contains(strtoupper(trim((string) $value)), 'MAN') ? 'Manual' : 'Automatic';
    }

    private function mapFuel(?string $value): string
    {
        $value = strtoupper(trim((string) $value));

        return (str_contains($value, 'DIESEL') || $value === 'DSL') ? 'Diesel' : 'Gasoline';
    }

    private function mapGender(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));
        if ($value === '') {
            return null;
        }
        if (str_contains($value, 'FEM') || $value === 'F') {
            return 'Female';
        }
        if (str_contains($value, 'MAL') || $value === 'M') {
            return 'Male';
        }

        return 'Other';
    }

    private function normalizePlate(?string $plate): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $plate) ?? '');
    }

    private function header(mixed $value): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim((string) $value)) ?? '');
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private function yes(mixed $value): bool
    {
        return str_starts_with(strtoupper(trim((string) $value)), 'Y');
    }

    private function number(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_numeric($value)) {
            return (float) $value;
        }
        $text = str_replace([',', '₱', ' '], '', (string) $value);

        return is_numeric($text) ? (float) $text : null;
    }

    private function yearValue(mixed $value): ?int
    {
        if (is_numeric($value)) {
            $year = (int) $value;

            return ($year >= 1980 && $year <= 2035) ? $year : null;
        }
        if (preg_match('/(19|20)\d{2}/', (string) $value, $match)) {
            return (int) $match[0];
        }

        return null;
    }

    private function dateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance(\DateTime::createFromInterface($value))->toDateString();
        }
        if (is_numeric($value)) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }
        try {
            return Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
