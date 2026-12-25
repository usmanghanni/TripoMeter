<?php

namespace App\Support;

use App\Models\Setting;
use App\SpeedTracker\Events\UpdateProgress;
use App\SpeedTracker\SpeedTracker;
use Native\Mobile\Attributes\On;
use Native\Mobile\Facades\Browser;

/**
 * For screens that offer a new version (native.partials.update): download it
 * in the app, then install it. Builds that can't, and iPhones, open the
 * release in the browser instead.
 */
trait UpdatesItself
{
    /**
     * A newer release to offer.
     *
     * @var array{version: string, installed: string, url: string, sha256: string|null, page: string, notes: string}|null
     */
    public ?array $update = null;

    /**
     * '' (not started), 'downloading', 'ready' or 'failed'.
     */
    public string $updateState = '';

    public int $updatePercent = 0;

    public ?string $updateError = null;

    /**
     * Install as soon as the download ends: the user asked for it.
     */
    public bool $installWhenReady = false;

    /**
     * Fetch the new version ahead of time, on Wi-Fi only.
     */
    private function downloadInBackground(): void
    {
        if (! $this->update || $this->updateState !== '' || ! (Setting::current()->auto_update ?? true)) {
            return;
        }

        $this->noteDownload(SpeedTracker::downloadUpdate($this->update['url'], $this->update['version'], $this->update['sha256'] ?? null, wifiOnly: true));
    }

    public function updateNow(): void
    {
        if (! $this->update) {
            return;
        }

        $this->updateError = null;

        if ($this->updateState === 'ready') {
            $this->installUpdate();

            return;
        }

        $status = SpeedTracker::downloadUpdate($this->update['url'], $this->update['version'], $this->update['sha256'] ?? null);

        if ($status === 'unavailable') {
            Browser::open($this->update['url']);

            return;
        }

        $this->installWhenReady = true;
        $this->noteDownload($status);

        if ($status === 'ready') {
            $this->installUpdate();
        }
    }

    #[On(UpdateProgress::class)]
    public function updateProgressed(string $state, string $version = '', int $percent = 0, ?string $error = null): void
    {
        if ($version !== ($this->update['version'] ?? null)) {
            return;
        }

        $this->updateState = $state;
        $this->updatePercent = $percent;
        $this->updateError = $state === 'failed' ? ($error ?? 'The update could not be downloaded.') : null;

        if ($state === 'ready' && $this->installWhenReady) {
            $this->installUpdate();
        }
    }

    private function noteDownload(string $status): void
    {
        $this->updateState = in_array($status, ['ready', 'downloading'], true) ? $status : '';
    }

    private function installUpdate(): void
    {
        $this->installWhenReady = false;

        match (SpeedTracker::installUpdate($this->update['version'])) {
            'permission_required' => $this->updateError = 'Allow this app to install updates on the screen that opened, then come back and tap Install.',
            'missing' => [$this->updateState, $this->updateError] = ['', 'The download is gone. Tap Update to fetch it again.'],
            'unavailable' => Browser::open($this->update['url']),
            default => null,
        };
    }
}
