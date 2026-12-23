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

use mod_videotrack\local\videosource\source;

/**
 * A video source for the tests, for the videos of videos.example.test. Every answer can be replaced.
 *
 * @package    mod_videotrack
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class video_source_fixture implements source {
    /** @var array Answers by method name; an exception is thrown instead of returned. */
    private $answers;

    /**
     * Constructor.
     *
     * @param array $answers Answers that replace the ones below, by method name.
     */
    public function __construct(array $answers = []) {
        $this->answers = $answers;
    }

    /**
     * The answer of a method.
     *
     * @param string $method The method.
     * @param mixed $default What it answers when the test replaced nothing.
     * @return mixed
     */
    private function answer(string $method, $default) {
        $answer = array_key_exists($method, $this->answers) ? $this->answers[$method] : $default;
        if ($answer instanceof \Throwable) {
            throw $answer;
        }
        return $answer;
    }

    /**
     * Claims the videos of videos.example.test.
     *
     * @param string $url The URL.
     * @return bool
     */
    public function claims(string $url): bool {
        return $this->answer('claims', strpos($url, 'https://videos.example.test/') === 0);
    }

    /**
     * A module of the plugin this class belongs to.
     *
     * @return string
     */
    public function player_module(): string {
        return $this->answer('player_module', 'mod_videotrack/fixture_player');
    }

    /**
     * Ninety seconds.
     *
     * @param string $url The URL.
     * @param \context $context The context.
     * @return int
     */
    public function duration(string $url, \context $context): int {
        return $this->answer('duration', 90);
    }

    /**
     * An address on this site.
     *
     * @param string $url The URL.
     * @param int $cmid The course module ID.
     * @return \moodle_url|null
     */
    public function thumbnail_url(string $url, int $cmid): ?\moodle_url {
        return $this->answer('thumbnail_url', new \moodle_url('/local/example/image.php', ['id' => $cmid]));
    }
}
