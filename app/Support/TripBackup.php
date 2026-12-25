<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\FuelFill;
use App\Models\Trip;
use App\Models\TripPoint;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * JSON backup of trips (with every recorded point) and fuel fill-ups.
 *
 * Imports skip anything already on the device: a trip with the same start
 * time, or a fill-up with the same date and odometer reading.
 */
class TripBackup
{
    public const FORMAT = 'tripometer-backup';

    public const VERSION = 1;

    private const POINT_INSERT_CHUNK = 500;

    /**
     * @param  list<int>  $tripIds
     * @return array{format: string, version: int, exported_at: string, trips: list<array<string, mixed>>, fuel_fills: list<array<string, mixed>>}
     */
    public static function build(array $tripIds, bool $includeFuel): array
    {
        $trips = Trip::whereKey($tripIds)
            ->whereNotNull('ended_at')
            ->with(['points', 'vehicle'])
            ->orderBy('started_at')
            ->get()
            ->map(fn (Trip $trip): array => [
                'vehicle' => $trip->vehicle?->name,
                'started_at' => $trip->started_at->toIso8601String(),
                'ended_at' => $trip->ended_at->toIso8601String(),
                'distance_m' => $trip->distance_m,
                'max_speed_mps' => $trip->max_speed_mps,
                'title' => $trip->title,
                'notes' => $trip->notes,
                'points' => $trip->points->map(fn (TripPoint $point): array => [
                    'timestamp' => $point->recorded_at->getTimestampMs(),
                    'latitude' => $point->latitude,
                    'longitude' => $point->longitude,
                    'speed_mps' => $point->speed_mps,
                    'accuracy' => $point->accuracy,
                    'heading' => $point->heading,
                    'altitude' => $point->altitude,
                ])->all(),
            ])
            ->all();

        $fuelFills = $includeFuel
            ? FuelFill::with('vehicle')->orderBy('odometer_km')->get()->map(fn (FuelFill $fill): array => [
                'vehicle' => $fill->vehicle?->name,
                'filled_on' => $fill->filled_on->toDateString(),
                'odometer_km' => $fill->odometer_km,
                'liters' => $fill->liters,
                'total_cost' => $fill->total_cost,
                'is_full_tank' => $fill->is_full_tank,
            ])->all()
            : [];

        $expenses = $includeFuel
            ? Expense::with('vehicle')->orderBy('spent_on')->get()->map(fn (Expense $expense): array => [
                'vehicle' => $expense->vehicle?->name,
                'spent_on' => $expense->spent_on->toDateString(),
                'category' => $expense->category,
                'title' => $expense->title,
                'amount' => $expense->amount,
                'odometer_km' => $expense->odometer_km,
                'next_due_km' => $expense->next_due_km,
                'notes' => $expense->notes,
            ])->all()
            : [];

        return [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601String(),
            'vehicles' => Vehicle::orderBy('id')->get()->map(fn (Vehicle $vehicle): array => [
                'name' => $vehicle->name,
                'tank_capacity_l' => $vehicle->tank_capacity_l,
                'oil_change_interval_km' => $vehicle->oil_change_interval_km,
                'oil_change_interval_months' => $vehicle->oil_change_interval_months,
            ])->all(),
            'trips' => $trips,
            'fuel_fills' => $fuelFills,
            'expenses' => $expenses,
        ];
    }

    /**
     * Write a backup to app storage and return its path.
     *
     * @param  array<string, mixed>  $backup
     */
    public static function write(array $backup): string
    {
        $directory = storage_path('app/exports');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        // Only the latest export is kept; the user saves it elsewhere.
        foreach (glob("{$directory}/*.json") ?: [] as $oldExport) {
            @unlink($oldExport);
        }

        $path = $directory.'/'.self::fileName();
        file_put_contents($path, json_encode($backup, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));

        return $path;
    }

    public static function fileName(): string
    {
        return 'tripometer-'.LocalTime::of(now())->format('Y-m-d-His').'.json';
    }

    /**
     * Read and validate a backup file.
     *
     * @return array{format: string, version: int, trips: list<array<string, mixed>>, fuel_fills: list<array<string, mixed>>}
     *
     * @throws InvalidArgumentException when the file isn't a readable Tripometer backup
     */
    public static function read(string $path): array
    {
        $contents = is_readable($path) ? file_get_contents($path) : false;
        $backup = $contents === false ? null : json_decode($contents, true);

        if (! is_array($backup) || ($backup['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('This file is not a '.config('app.name').' backup.');
        }

        $validator = Validator::make($backup, [
            'version' => ['required', 'integer', 'max:'.self::VERSION],
            'trips' => ['present', 'array'],
            'trips.*.started_at' => ['required', 'date'],
            'trips.*.ended_at' => ['nullable', 'date'],
            'trips.*.distance_m' => ['nullable', 'numeric'],
            'trips.*.max_speed_mps' => ['nullable', 'numeric'],
            'trips.*.points' => ['nullable', 'array'],
            'fuel_fills' => ['present', 'array'],
            'fuel_fills.*.filled_on' => ['required', 'date'],
            'fuel_fills.*.odometer_km' => ['required', 'numeric'],
            'fuel_fills.*.liters' => ['required', 'numeric'],
            'expenses' => ['nullable', 'array'],
            'expenses.*.spent_on' => ['required', 'date'],
            'expenses.*.category' => ['required', 'string'],
            'expenses.*.amount' => ['nullable', 'numeric'],
        ], [
            'version.max' => 'This backup was made by a newer version of the app. Update it first.',
        ]);

        if ($validator->fails()) {
            throw new InvalidArgumentException($validator->errors()->first());
        }

        $backup['trips'] = array_values($backup['trips']);
        $backup['fuel_fills'] = array_values($backup['fuel_fills']);
        // Backups from before expenses existed have none.
        $backup['expenses'] = array_values($backup['expenses'] ?? []);
        $backup['vehicles'] = array_values(array_filter((array) ($backup['vehicles'] ?? []), 'is_array'));

        return $backup;
    }

    /**
     * What a backup contains, for choosing what to import.
     *
     * @param  array{trips: list<array<string, mixed>>, fuel_fills: list<array<string, mixed>>, expenses: list<array<string, mixed>>}  $backup
     * @return array{trips: list<array{index: int, title: string|null, started_at: string, distance_m: float, points: int, exists: bool}>, fuel_fills: int, new_fuel_fills: int, expenses: int, new_expenses: int}
     */
    public static function summarize(array $backup): array
    {
        return [
            'trips' => array_map(fn (array $trip, int $index): array => [
                'index' => $index,
                'title' => $trip['title'] ?? null,
                'started_at' => self::localTime($trip['started_at'])->toDateTimeString(),
                'distance_m' => (float) ($trip['distance_m'] ?? 0),
                'points' => count($trip['points'] ?? []),
                'exists' => self::tripExists($trip),
            ], $backup['trips'], array_keys($backup['trips'])),
            'fuel_fills' => count($backup['fuel_fills']),
            'new_fuel_fills' => count(array_filter($backup['fuel_fills'], fn (array $fill): bool => ! self::fuelFillExists($fill))),
            'expenses' => count($backup['expenses']),
            'new_expenses' => count(array_filter($backup['expenses'], fn (array $expense): bool => ! self::expenseExists($expense))),
        ];
    }

    /**
     * Import the chosen trips (by their index in the backup) and, optionally,
     * the fuel log and expenses, skipping anything already on the device.
     *
     * @param  array{trips: list<array<string, mixed>>, fuel_fills: list<array<string, mixed>>, expenses: list<array<string, mixed>>}  $backup
     * @param  list<int>  $tripIndexes
     * @return array{trips: int, fuel_fills: int, expenses: int, skipped: int}
     */
    public static function import(array $backup, array $tripIndexes, bool $includeFuel): array
    {
        return DB::transaction(function () use ($backup, $tripIndexes, $includeFuel): array {
            $result = ['trips' => 0, 'fuel_fills' => 0, 'expenses' => 0, 'skipped' => 0];

            // Records go to the vehicle with the same name (created when
            // missing); backups without vehicles use the current one.
            $vehicleIds = [];
            $vehicleFor = function (array $record) use ($backup, &$vehicleIds): ?int {
                $name = is_string($record['vehicle'] ?? null) ? trim($record['vehicle']) : '';

                return $name === '' ? null : $vehicleIds[$name] ??= Vehicle::firstOrCreate(
                    ['name' => $name],
                    self::vehicleAttributes($backup['vehicles'], $name),
                )->id;
            };

            foreach (array_unique($tripIndexes) as $index) {
                $data = $backup['trips'][$index] ?? null;

                if ($data === null) {
                    continue;
                }

                if (self::tripExists($data)) {
                    $result['skipped']++;

                    continue;
                }

                self::importTrip($data, $vehicleFor($data));
                $result['trips']++;
            }

            if ($includeFuel) {
                // Decided before anything is added, so identical entries within
                // the backup (two equal tolls in a day) are all kept.
                $newFills = array_filter($backup['fuel_fills'], fn (array $fill): bool => ! self::fuelFillExists($fill));
                $newExpenses = array_filter($backup['expenses'], fn (array $expense): bool => ! self::expenseExists($expense));
                $result['skipped'] += count($backup['fuel_fills']) - count($newFills) + count($backup['expenses']) - count($newExpenses);

                foreach ($newFills as $fill) {
                    FuelFill::create([
                        'vehicle_id' => $vehicleFor($fill),
                        'filled_on' => Carbon::parse($fill['filled_on'])->toDateString(),
                        'odometer_km' => (float) $fill['odometer_km'],
                        'liters' => (float) $fill['liters'],
                        'total_cost' => (float) ($fill['total_cost'] ?? 0),
                        'is_full_tank' => (bool) ($fill['is_full_tank'] ?? true),
                    ]);
                    $result['fuel_fills']++;
                }

                foreach ($newExpenses as $expense) {
                    Expense::create([
                        'vehicle_id' => $vehicleFor($expense),
                        'spent_on' => Carbon::parse($expense['spent_on'])->toDateString(),
                        'category' => array_key_exists($expense['category'], Expense::CATEGORIES) ? $expense['category'] : 'other',
                        'title' => $expense['title'] ?? null,
                        'amount' => (float) ($expense['amount'] ?? 0),
                        'odometer_km' => self::floatOrNull($expense['odometer_km'] ?? null),
                        'next_due_km' => self::floatOrNull($expense['next_due_km'] ?? null),
                        'notes' => $expense['notes'] ?? null,
                    ]);
                    $result['expenses']++;
                }
            }

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function importTrip(array $data, ?int $vehicleId): void
    {
        $startedAt = self::localTime($data['started_at']);

        $trip = Trip::create([
            'vehicle_id' => $vehicleId,
            'started_at' => $startedAt,
            'ended_at' => isset($data['ended_at']) ? self::localTime($data['ended_at']) : $startedAt,
            'distance_m' => (float) ($data['distance_m'] ?? 0),
            'max_speed_mps' => (float) ($data['max_speed_mps'] ?? 0),
            'title' => $data['title'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        $dateFormat = $trip->getDateFormat();

        collect($data['points'] ?? [])
            ->filter(fn (mixed $point): bool => is_array($point) && is_numeric($point['latitude'] ?? null) && is_numeric($point['longitude'] ?? null) && is_numeric($point['timestamp'] ?? null))
            ->map(fn (array $point): array => [
                'trip_id' => $trip->id,
                'latitude' => (float) $point['latitude'],
                'longitude' => (float) $point['longitude'],
                'speed_mps' => self::floatOrNull($point['speed_mps'] ?? null),
                'accuracy' => self::floatOrNull($point['accuracy'] ?? null),
                'heading' => self::floatOrNull($point['heading'] ?? null),
                'altitude' => self::floatOrNull($point['altitude'] ?? null),
                'recorded_at' => Carbon::createFromTimestampMs((int) $point['timestamp'])->setTimezone(config('app.timezone'))->format($dateFormat),
            ])
            ->chunk(self::POINT_INSERT_CHUNK)
            ->each(fn ($chunk) => TripPoint::insert($chunk->values()->all()));
    }

    /**
     * Settings for a vehicle created on import, from the backup's list.
     *
     * @param  list<array<string, mixed>>  $vehicles
     * @return array{tank_capacity_l?: float, oil_change_interval_km?: int, oil_change_interval_months?: int}
     */
    private static function vehicleAttributes(array $vehicles, string $name): array
    {
        $vehicle = collect($vehicles)->first(fn (mixed $vehicle): bool => is_array($vehicle) && ($vehicle['name'] ?? null) === $name) ?? [];

        return array_filter([
            'tank_capacity_l' => self::floatOrNull($vehicle['tank_capacity_l'] ?? null),
            'oil_change_interval_km' => is_numeric($vehicle['oil_change_interval_km'] ?? null) ? (int) $vehicle['oil_change_interval_km'] : null,
            'oil_change_interval_months' => is_numeric($vehicle['oil_change_interval_months'] ?? null) ? (int) $vehicle['oil_change_interval_months'] : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $trip
     */
    private static function tripExists(array $trip): bool
    {
        return Trip::where('started_at', self::localTime($trip['started_at']))->exists();
    }

    /**
     * @param  array<string, mixed>  $fill
     */
    private static function fuelFillExists(array $fill): bool
    {
        return FuelFill::whereDate('filled_on', Carbon::parse($fill['filled_on'])->toDateString())
            ->where('odometer_km', (float) $fill['odometer_km'])
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $expense
     */
    private static function expenseExists(array $expense): bool
    {
        return Expense::whereDate('spent_on', Carbon::parse($expense['spent_on'])->toDateString())
            ->where('category', $expense['category'])
            ->where('amount', (float) ($expense['amount'] ?? 0))
            ->exists();
    }

    private static function localTime(string $time): Carbon
    {
        return Carbon::parse($time)->setTimezone(config('app.timezone'));
    }

    private static function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
