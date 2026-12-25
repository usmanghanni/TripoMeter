<?php

namespace App\NativeComponents;

use App\Models\SavedPlace;
use Illuminate\View\View;
use Native\Mobile\Edge\NativeComponent;
use Native\Mobile\Facades\Dialog;

/**
 * Renames, re-labels or deletes a saved place (/places/{id}).
 */
class PlaceForm extends NativeComponent
{
    public int $placeId = 0;

    public string $name = '';

    public string $kind = 'other';

    public ?string $nameError = null;

    public function mount(): void
    {
        $place = SavedPlace::find($this->param('id'));

        if (! $place) {
            $this->back();

            return;
        }

        $this->placeId = $place->id;
        $this->name = $place->name;
        $this->kind = $place->kind;
    }

    public function navTitle(): string
    {
        return 'Edit place';
    }

    public function setKind(string $kind): void
    {
        if (array_key_exists($kind, SavedPlace::KINDS)) {
            $this->kind = $kind;
        }
    }

    public function save(): void
    {
        $name = trim($this->name);

        if ($name === '' || mb_strlen($name) > 80) {
            $this->nameError = $name === '' ? 'Give the place a name.' : 'Use 80 characters or fewer.';

            return;
        }

        SavedPlace::find($this->placeId)?->change($this->kind, $name);
        $this->back();
    }

    public function confirmDelete(): void
    {
        Dialog::alert('Delete saved place?', 'You can search for it and save it again later.', ['Cancel', 'Delete'])
            ->id('delete-place')
            ->buttonPressed(function (object $event): void {
                if (($event->label ?? null) === 'Delete') {
                    SavedPlace::whereKey($this->placeId)->delete();
                    $this->back();
                }
            });
    }

    public function render(): View
    {
        $place = SavedPlace::find($this->placeId);

        return view('native.place-form', [
            'position' => $place ? $place->latitude.','.$place->longitude : null,
            // The place now holding the chosen label, which would lose it.
            'replaces' => $this->kind === 'other' ? null : SavedPlace::where('kind', $this->kind)->whereKeyNot($this->placeId)->first(),
        ]);
    }
}
