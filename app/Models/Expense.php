<?php

namespace App\Models;

use App\Icons\Android;
use App\Icons\Ios;
use App\Models\Concerns\BelongsToVehicle;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A car expense other than fuel: oil changes, services, tyres, insurance...
 */
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use BelongsToVehicle, HasFactory;

    /**
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'oil_change' => 'Oil change',
        'service' => 'Service',
        'tyres' => 'Tyres',
        'repair' => 'Repair',
        'insurance' => 'Insurance',
        'tax' => 'Tax & fees',
        'wash' => 'Wash',
        'parking' => 'Parking & tolls',
        'other' => 'Other',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = ['vehicle_id', 'spent_on', 'category', 'title', 'amount', 'odometer_km', 'next_due_km', 'notes'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spent_on' => 'date',
            'amount' => 'float',
            'odometer_km' => 'float',
            'next_due_km' => 'float',
        ];
    }

    protected function categoryLabel(): Attribute
    {
        return Attribute::get(fn (): string => self::CATEGORIES[$this->category] ?? self::CATEGORIES['other']);
    }

    /**
     * @return array{ios: Ios, android: Android}
     */
    public static function icon(string $category): array
    {
        return match ($category) {
            'oil_change' => ['ios' => Ios::OilcanFill, 'android' => Android::OilBarrel],
            'service' => ['ios' => Ios::WrenchAndScrewdriver, 'android' => Android::CarRepair],
            'tyres' => ['ios' => Ios::Tirepressure, 'android' => Android::TireRepair],
            'repair' => ['ios' => Ios::HammerFill, 'android' => Android::Handyman],
            'insurance' => ['ios' => Ios::ShieldFill, 'android' => Android::Shield],
            'tax' => ['ios' => Ios::DocTextFill, 'android' => Android::ReceiptLong],
            'wash' => ['ios' => Ios::Sparkles, 'android' => Android::LocalCarWash],
            'parking' => ['ios' => Ios::ParkingsignCircle, 'android' => Android::LocalParking],
            default => ['ios' => Ios::TagFill, 'android' => Android::Sell],
        };
    }

    /**
     * Total spent per category since a date, largest first.
     *
     * @return array<string, float>
     */
    public static function totalsByCategory(\DateTimeInterface $since): array
    {
        return static::forVehicle()->whereDate('spent_on', '>=', $since)
            ->get(['category', 'amount'])
            ->groupBy('category')
            ->map(fn ($expenses): float => (float) $expenses->sum('amount'))
            ->sortDesc()
            ->all();
    }
}
