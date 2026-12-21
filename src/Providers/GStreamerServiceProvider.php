<?php

namespace Jovian\Media\GStreamer\Providers;

use Surface\Media\MediaPlayerManager;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Media\GStreamer\Media\GStreamerPlayer;

class GStreamerServiceProvider extends ServiceProvider
{
    /**
     * Adds this library's player to topside's manager, for config.media.player to name.
     */
    public function register(): void
    {
        $this->callAfterResolving(
            MediaPlayerManager::class,
            fn(MediaPlayerManager $players) => $players->extend('gstreamer', fn() => new GStreamerPlayer()),
        );
    }
}
