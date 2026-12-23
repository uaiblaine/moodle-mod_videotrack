<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_videotrack\local\videosource;

use mod_videotrack\hook\video_sources;

/**
 * The video sources other plugins provide, and what they answer about a video URL.
 *
 * A source that fails never breaks the page. One that cannot say whether it plays a URL is passed over, and a duration or
 * an image it cannot give is treated as unknown. A developer is told with a debugging message.
 *
 * @package    mod_videotrack
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class registry {
    /**
     * Whether any plugin provides a video source.
     *
     * @return bool
     */
    public static function has_sources(): bool {
        return self::sources() !== [];
    }

    /**
     * The AMD module that plays a video URL instead of the activity's own player.
     *
     * @param string $url Sanitized video URL, or an empty string for an uploaded video.
     * @return string The module, or an empty string when no source claims the URL.
     */
    public static function player_module(string $url): string {
        return self::find($url)[1];
    }

    /**
     * The duration of a video URL, as its source knows it.
     *
     * @param string $url Sanitized video URL, or an empty string for an uploaded video.
     * @param \context $context The course of the activity's form, or the activity.
     * @return int Whole seconds, or 0 when no source knows it.
     */
    public static function duration(string $url, \context $context): int {
        [$source] = self::find($url);
        try {
            return $source ? max(0, $source->duration($url, $context)) : 0;
        } catch (\Throwable $e) {
            self::report($source, $e->getMessage());
            return 0;
        }
    }

    /**
     * The address of the image of a video URL, as its source gives it.
     *
     * @param string $url Sanitized video URL, or an empty string for an uploaded video.
     * @param int $cmid The activity's course module ID.
     * @return string The address, or an empty string when there is none.
     */
    public static function thumbnail_url(string $url, int $cmid): string {
        [$source] = self::find($url);
        try {
            $thumbnail = $source ? $source->thumbnail_url($url, $cmid) : null;
            return $thumbnail ? $thumbnail->out(false) : '';
        } catch (\Throwable $e) {
            self::report($source, $e->getMessage());
            return '';
        }
    }

    /**
     * The first source that claims a video URL, with its player.
     *
     * @param string $url Sanitized video URL, or an empty string for an uploaded video.
     * @return array The source and its AMD module, or null and an empty string.
     */
    private static function find(string $url): array {
        if ($url === '' || self::is_builtin($url)) {
            return [null, ''];
        }
        foreach (self::sources() as $source) {
            try {
                if (!$source->claims($url)) {
                    continue;
                }
                $module = $source->player_module();
                if (self::owns_module($source, $module)) {
                    return [$source, $module];
                }
                self::report($source, 'its player is not a module of its own plugin');
            } catch (\Throwable $e) {
                self::report($source, $e->getMessage());
            }
        }
        return [null, ''];
    }

    /**
     * Whether the activity plays a URL itself, whatever other plugins claim.
     *
     * @param string $url Sanitized video URL.
     * @return bool
     */
    private static function is_builtin(string $url): bool {
        return videotrack_extract_youtube_id($url) !== ''
            || videotrack_is_gdrive_url($url)
            || videotrack_is_allowed_heygen_url($url)
            || videotrack_is_obfuscated_heygen_files_url($url)
            || videotrack_is_heygen_cdn_url($url);
    }

    /**
     * Whether a source's player is an AMD module of the plugin the source belongs to.
     *
     * @param source $source The source.
     * @param string $module The module.
     * @return bool
     */
    private static function owns_module(source $source, string $module): bool {
        // A class belongs to the plugin its namespace starts with.
        $component = (string)strstr(get_class($source), '\\', true);
        return $component !== ''
            && preg_match('~^' . preg_quote($component, '~') . '(?:/[A-Za-z0-9_-]+)+$~D', $module) === 1;
    }

    /**
     * The sources the hook callbacks add.
     *
     * A plugin whose callback throws loses its own sources only. Moodle ends a dispatch at that callback, so every
     * callback is then asked again, each with a hook of its own: all a callback does is add its sources.
     *
     * @return source[]
     */
    private static function sources(): array {
        // Before Moodle 4.4 there is no \core\di and there are no sources.
        if (!class_exists('\\core\\di')) {
            return [];
        }
        $manager = \core\di::get(\core\hook\manager::class);
        $hook = new video_sources();
        try {
            $manager->dispatch($hook);
            return $hook->get_sources();
        } catch (\Throwable $e) {
            $sources = [];
        }
        // The definitions and not the listeners, which load the class of each callback outside the try.
        foreach ($manager->get_callbacks_for_hook(video_sources::class) as $definition) {
            if ($definition['disabled']) {
                continue;
            }
            $hook = new video_sources();
            try {
                call_user_func($definition['callback'], $hook);
                $sources = array_merge($sources, $hook->get_sources());
            } catch (\Throwable $e) {
                debugging(
                    "VideoTrack: the video sources of {$definition['callback']} were skipped: " . $e->getMessage(),
                    DEBUG_DEVELOPER
                );
            }
        }
        return $sources;
    }

    /**
     * Tell a developer that a source was left out of something.
     *
     * @param source $source The source.
     * @param string $problem What happened.
     * @return void
     */
    private static function report(source $source, string $problem): void {
        debugging('VideoTrack: the video source ' . get_class($source) . ' was skipped: ' . $problem, DEBUG_DEVELOPER);
    }
}
