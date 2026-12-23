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

namespace mod_videotrack\tests\fixtures;

use mod_videotrack\hook\video_sources;

/**
 * Callbacks of the video sources hook, as other plugins would have them. See video_sources_hooks.php.
 *
 * @package    mod_videotrack
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class video_sources_callbacks {
    /**
     * Adds a source and then fails.
     *
     * @param video_sources $hook The hook.
     * @return void
     */
    public static function broken(video_sources $hook): void {
        $hook->add_source(new video_source_fixture(['player_module' => 'mod_videotrack/fixture_broken']));
        throw new \Error('The fixture plugin is broken');
    }

    /**
     * Adds a source, in a callback the site turned off.
     *
     * @param video_sources $hook The hook.
     * @return void
     */
    public static function disabled(video_sources $hook): void {
        $hook->add_source(new video_source_fixture(['player_module' => 'mod_videotrack/fixture_disabled']));
    }

    /**
     * Adds a source, after the others.
     *
     * @param video_sources $hook The hook.
     * @return void
     */
    public static function last(video_sources $hook): void {
        $hook->add_source(new video_source_fixture());
    }
}
