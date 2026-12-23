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

/**
 * A video source another plugin provides: which video URLs are its own and which AMD module plays them.
 *
 * It is registered through {@see \mod_videotrack\hook\video_sources}. The guide is docs/video-sources.md.
 *
 * @package    mod_videotrack
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface source {
    /**
     * Whether a video URL is played by this source.
     *
     * YouTube, Google Drive and HeyGen URLs are never asked about: the activity plays them itself. A claimed URL is
     * played by the source also when it would be a direct link to a file.
     *
     * @param string $url The video URL of an activity, or one typed in its form.
     * @return bool
     */
    public function claims(string $url): bool;

    /**
     * The AMD module of the player. It must belong to the plugin the source's class belongs to.
     *
     * @return string For example local_example/player.
     */
    public function player_module(): string;

    /**
     * The duration of a video, asked on the server while the activity form is filled in and when the activity is saved.
     *
     * It decides how much of the video a student has to watch, so it must come from the service and not from a browser.
     *
     * @param string $url A URL this source claims.
     * @param \context $context The course of the activity's form, or the activity.
     * @return int Whole seconds, or 0 when it is not known: the teacher then types it.
     */
    public function duration(string $url, \context $context): int;

    /**
     * The address of a video's image, for the activity's card on the course page.
     *
     * It is an address of this site: the course page shows it before the student accepted the external media notice.
     * Everybody who sees the card gets it and it is cached with the course, so it must not be a signed address.
     *
     * @param string $url A URL this source claims.
     * @param int $cmid The activity's course module ID.
     * @return \moodle_url|null Null for the card without an image.
     */
    public function thumbnail_url(string $url, int $cmid): ?\moodle_url;
}
