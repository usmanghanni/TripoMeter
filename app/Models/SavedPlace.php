<?php

namespace App\Models;

use App\Icons\Android;
use App\Icons\Ios;
use Database\Factories\SavedPlaceFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A bookmarked destination. There is at most one home and one work.
 */
class SavedPlace extends Model
{
    /** @use HasFactory<SavedPlaceFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    public const KINDS = [
        'home' => 'Home',
        'work' => 'Work',
        'other' => 'Other',
    ];

    /**
     * About 20 metres, in degrees.
     */
    private const SAME_SPOT = 0.0002;

    /**
     * @var list<string>
     */
    protected $fillable = ['kind', 'name', 'latitude', 'longitude'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    /**
     * "Home", "Work" or the place's own name.
     */
    protected function title(): Attribute
    {
        return Attribute::get(fn (): string => $this->kind === 'other' ? $this->name : (self::KINDS[$this->kind] ?? $this->name));
    }

    public static function ofKind(string $kind): ?self
    {
        return static::where('kind', $kind)->first();
    }

    /**
     * The saved place at a position, if there is one.
     */
    public static function at(float $latitude, float $longitude): ?self
    {
        return static::whereBetween('latitude', [$latitude - self::SAME_SPOT, $latitude + self::SAME_SPOT])
            ->whereBetween('longitude', [$longitude - self::SAME_SPOT, $longitude + self::SAME_SPOT])
            ->first();
    }

    /**
     * Rename or change the kind. A previous home or work stays as an ordinary
     * place.
     */
    public function change(string $kind, string $name): void
    {
        DB::transaction(function () use ($kind, $name): void {
            if ($kind !== 'other') {
                static::where('kind', $kind)->whereKeyNot($this->getKey())->update(['kind' => 'other']);
            }

            $this->fill(['kind' => $kind, 'name' => $name])->save();
        });
    }

    /**
     * @return array{ios: Ios, android: Android}
     */
    public static function icon(string $kind): array
    {
        return match ($kind) {
            'home' => ['ios' => Ios::HouseFill, 'android' => Android::Home],
            'work' => ['ios' => Ios::BriefcaseFill, 'android' => Android::Work],
            default => ['ios' => Ios::BookmarkFill, 'android' => Android::Bookmark],
        };
    }

    /**
     * @return array{name: string, latitude: float, longitude: float}
     */
    public function destination(): array
    {
        return ['name' => $this->title, 'latitude' => $this->latitude, 'longitude' => $this->longitude];
    }
}
