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

namespace mod_videotrack;

use mod_videotrack\external\resolve_heygen_metadata;
use mod_videotrack\hook\video_sources;
use mod_videotrack\local\videosource\registry;
use mod_videotrack\local\videosource\source;
use mod_videotrack\tests\fixtures\video_source_fixture;
use mod_videotrack\tests\fixtures\video_sources_callbacks;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/videotrack/lib.php');
require_once(__DIR__ . '/fixtures/video_source_fixture.php');
require_once(__DIR__ . '/fixtures/video_sources_callbacks.php');

/**
 * Video sources that other plugins provide, and an activity without them.
 *
 * @package    mod_videotrack
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_videotrack\local\videosource\registry
 * @covers     \mod_videotrack\hook\video_sources
 */
final class videosource_test extends \advanced_testcase {
    /** @var string A video of the fixture source. */
    private const VIDEO = 'https://videos.example.test/watch/1';

    /** @var string A video no source claims. */
    private const OTHER = 'https://cdn.example.com/lecture.mp4';

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
    }

    /**
     * Register these sources, and no other. Skips the test before Moodle 4.4, where there are no video sources.
     *
     * @param source ...$sources The sources.
     * @return void
     */
    private function provide(source ...$sources): void {
        $this->skip_without_video_sources();
        $this->redirectHook(video_sources::class, function (video_sources $hook) use ($sources): void {
            foreach ($sources as $source) {
                $hook->add_source($source);
            }
        });
    }

    /**
     * Skip the test before Moodle 4.4.
     *
     * @return void
     */
    private function skip_without_video_sources(): void {
        if (!class_exists('\\core\\di')) {
            $this->markTestSkipped('Video sources of other plugins need Moodle 4.4.');
        }
    }

    /**
     * Save a new activity the way the form does.
     *
     * @param array $data Data over the defaults.
     * @return \stdClass The stored record, with its cmid.
     */
    private function add_activity(array $data = []): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $course = $this->getDataGenerator()->create_course();
        $cmid = add_course_module((object)[
            'course' => $course->id,
            'module' => $DB->get_field('modules', 'id', ['name' => 'videotrack'], MUST_EXIST),
            'instance' => 0,
            'section' => 0,
        ]);
        $id = videotrack_add_instance((object)array_merge([
            'course' => $course->id,
            'coursemodule' => $cmid,
            'name' => 'Lecture',
            'videourl' => self::VIDEO,
            'targetpercent' => 80,
            'manualtime' => 0,
        ], $data));
        $DB->set_field('course_modules', 'instance', $id, ['id' => $cmid]);
        course_add_cm_to_section($course->id, $cmid, 0);
        $record = $DB->get_record('videotrack', ['id' => $id], '*', MUST_EXIST);
        $record->cmid = $cmid;
        return $record;
    }

    /**
     * Render the player of an activity page.
     *
     * @param string $sourcemodule The module of the source, or an empty string.
     * @param bool $isexternalmedia Whether the privacy notice is shown first.
     * @return array The HTML and the JavaScript.
     */
    private function render(string $sourcemodule, bool $isexternalmedia): array {
        global $OUTPUT, $PAGE;
        $PAGE->set_url('/mod/videotrack/view.php', ['id' => 7]);
        $html = $OUTPUT->render_from_template('mod_videotrack/player', [
            'cmid' => 7,
            'videourl' => self::VIDEO,
            'sourcemodule' => $sourcemodule,
            'isexternalmedia' => $isexternalmedia,
        ]);
        return [$html, $PAGE->requires->get_end_code()];
    }

    /**
     * Before Moodle 4.4 there are no sources.
     */
    public function test_there_are_no_sources_without_the_hooks(): void {
        if (class_exists('\\core\\di')) {
            $this->markTestSkipped('This Moodle has the hooks.');
        }
        $this->assertSame('', registry::player_module(self::VIDEO));
        $this->assertSame(0, registry::duration(self::VIDEO, \context_system::instance()));
        $this->assertSame('', registry::thumbnail_url(self::VIDEO, 7));
    }

    /**
     * Without a source, a URL keeps its player, the duration typed by the teacher and its card.
     */
    public function test_nothing_changes_without_a_source(): void {
        $activity = $this->add_activity(['videourl' => self::OTHER, 'manualtime' => 33]);
        $this->assertSame('', registry::player_module(self::OTHER));
        $this->assertEquals(33, $activity->manualtime);
        $thumb = videotrack_resolve_subtile_thumb($activity, $activity->cmid);
        $this->assertSame('video', $thumb['thumbtype']);
        $this->assertStringContainsString('/mod/videotrack/preview.php', $thumb['thumburl']);

        [$html, $js] = $this->render('', false);
        $this->assertStringContainsString('<source src="' . self::VIDEO . '"', $html);
        [$gated] = $this->render('', true);
        $this->assertStringContainsString('<source id="vt-video-source" data-external-src="' . self::VIDEO . '"', $gated);
        $this->assertStringNotContainsString('source.init(', $js);
    }

    /**
     * A source plays the URLs it claims, and never those the activity plays itself.
     */
    public function test_a_source_plays_what_it_claims(): void {
        $this->provide(new video_source_fixture());
        $this->assertSame('mod_videotrack/fixture_player', registry::player_module(self::VIDEO));
        $this->assertSame('', registry::player_module(self::OTHER));
        $this->assertSame('', registry::player_module(''));

        $this->provide(new video_source_fixture(['claims' => true]));
        $this->assertSame('mod_videotrack/fixture_player', registry::player_module(self::OTHER));
        $builtin = [
            '',
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'https://drive.google.com/file/d/1A2b3C4d5E/preview',
            'https://app.heygen.com/videos/0123456789abcdef0123456789abcdef',
            'https://resource2.heygen.ai/video/transcode/0123456789abcdef0123456789abcdef/1080p.mp4',
            'https://files2.heygen.ai/videos-obfuscate-signed-url/0123456789abcdef0123456789abcdef.mp4',
        ];
        foreach ($builtin as $url) {
            $this->assertSame('', registry::player_module($url), $url);
        }
    }

    /**
     * A source that fails is left out: the next one is asked, and without another the activity plays the URL itself.
     */
    public function test_a_source_that_fails_is_left_out(): void {
        $this->skip_without_video_sources();
        $broken = [
            ['claims' => new \Error('No answer')],
            ['player_module' => new \Error('No answer')],
            ['player_module' => 'local_other/player'],
            ['player_module' => 'mod_videotrack'],
            ['player_module' => "mod_videotrack/player'\n"],
        ];
        foreach ($broken as $answers) {
            $this->provide(new video_source_fixture($answers), new video_source_fixture());
            $this->assertSame('mod_videotrack/fixture_player', registry::player_module(self::VIDEO));
            $this->assertDebuggingCalled();
            $this->provide(new video_source_fixture($answers));
            $this->assertSame('', registry::player_module(self::VIDEO));
            $this->assertDebuggingCalled();
        }

        $this->provide(new video_source_fixture(['duration' => new \Error('No answer')]));
        $this->assertSame(0, registry::duration(self::VIDEO, \context_system::instance()));
        $this->assertDebuggingCalled();
        $this->provide(new video_source_fixture(['thumbnail_url' => new \Error('No answer')]));
        $this->assertSame('', registry::thumbnail_url(self::VIDEO, 7));
        $this->assertDebuggingCalled();
    }

    /**
     * A plugin whose hook callback fails loses its own source, and the plugins after it keep theirs.
     */
    public function test_a_callback_that_fails_keeps_the_other_sources(): void {
        global $CFG;
        $this->skip_without_video_sources();
        $CFG->hooks_callback_overrides = [
            video_sources::class => [video_sources_callbacks::class . '::disabled' => ['disabled' => true]],
        ];
        \core\di::set(\core\hook\manager::class, \core\hook\manager::phpunit_get_instance([
            'mod_videotrack' => __DIR__ . '/fixtures/video_sources_hooks.php',
        ]));
        $this->assertSame('mod_videotrack/fixture_player', registry::player_module(self::VIDEO));
        $this->assertDebuggingCalled(
            'VideoTrack: the video sources of ' . video_sources_callbacks::class
                . '::broken were skipped: The fixture plugin is broken'
        );
    }

    /**
     * The duration the source knows is stored over the typed one, and the typed one stays when it knows none.
     */
    public function test_the_duration_of_the_source_is_stored(): void {
        global $DB;
        $this->provide(new video_source_fixture());
        $activity = $this->add_activity(['manualtime' => 5]);
        $this->assertEquals(90, $activity->manualtime);
        $this->assertSame(90, videotrack_resolve_authoritative_duration($activity, 0));

        $update = [
            'instance' => $activity->id,
            'coursemodule' => $activity->cmid,
            'course' => $activity->course,
            'videourl' => self::VIDEO,
            'manualtime' => 12,
        ];
        videotrack_update_instance((object)$update);
        $this->assertEquals(90, $DB->get_field('videotrack', 'manualtime', ['id' => $activity->id]));

        foreach ([0, -4] as $unknown) {
            $this->provide(new video_source_fixture(['duration' => $unknown]));
            $this->assertSame(0, registry::duration(self::VIDEO, \context_system::instance()));
            videotrack_update_instance((object)$update);
            $this->assertEquals(12, $DB->get_field('videotrack', 'manualtime', ['id' => $activity->id]));
        }
    }

    /**
     * The form asks for no duration when the source knows it.
     */
    public function test_the_form_takes_the_duration_of_the_source(): void {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/mod/videotrack/mod_form.php');
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $PAGE->set_course($course);
        $PAGE->set_url('/course/modedit.php', ['add' => 'videotrack', 'course' => $course->id]);
        $form = new \mod_videotrack_mod_form((object)[
            'course' => $course->id,
            'section' => 0,
            'module' => $DB->get_field('modules', 'id', ['name' => 'videotrack'], MUST_EXIST),
            'modulename' => 'videotrack',
            'instance' => '',
            'add' => 'videotrack',
            'update' => 0,
            'return' => 0,
            'sr' => 0,
            'cmidnumber' => '',
        ], 0, null, $course);
        $data = [
            'name' => 'Lecture',
            'modulename' => 'videotrack',
            'instance' => 0,
            'coursemodule' => 0,
            'cmidnumber' => '',
            'availabilityconditionsjson' => '',
            'videourl' => self::VIDEO,
            'video' => file_get_unused_draft_itemid(),
            'completionunlocked' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionview' => 1,
            'targetpercentenabled' => 1,
            'targetpercent' => 80,
        ];
        $this->provide(new video_source_fixture());
        $this->assertArrayNotHasKey('manualtime_group', $form->validation($data, []));
        $this->provide(new video_source_fixture(['duration' => 0]));
        $this->assertArrayHasKey('manualtime_group', $form->validation($data, []));
    }

    /**
     * The form's page learns the duration from the server only where a plugin provides a source.
     */
    public function test_the_form_page_is_told_the_duration_of_the_source(): void {
        $this->setAdminUser();
        $_POST['sesskey'] = sesskey();
        $this->provide(new video_source_fixture());
        $this->assertTrue(registry::has_sources());
        $activity = $this->add_activity();
        $ask = static function (string $url) use ($activity): array {
            return resolve_heygen_metadata::execute(\context_module::instance($activity->cmid)->id, $url);
        };
        $this->assertSame(['resolved' => true, 'duration' => 90, 'mp4url' => ''], $ask(self::VIDEO));
        $this->assertSame(['resolved' => false, 'duration' => 0, 'mp4url' => ''], $ask(self::OTHER));
        $this->provide();
        $this->assertFalse(registry::has_sources());
        $this->assertSame(['resolved' => false, 'duration' => 0, 'mp4url' => ''], $ask(self::VIDEO));
    }

    /**
     * The card on the course page shows the image of the source.
     */
    public function test_the_card_shows_the_image_of_the_source(): void {
        $this->provide(new video_source_fixture());
        $activity = $this->add_activity(['displaymode' => 1]);
        $this->assertSame(
            ['thumbtype' => 'image', 'thumburl' => 'https://www.example.com/moodle/local/example/image.php?id=' . $activity->cmid],
            videotrack_resolve_subtile_thumb($activity, $activity->cmid)
        );
        $this->provide(new video_source_fixture(['thumbnail_url' => null]));
        $this->assertSame('none', videotrack_resolve_subtile_thumb($activity, $activity->cmid)['thumbtype']);
    }

    /**
     * The page gives the source's module the activity's own video element, empty, and after the privacy notice only.
     */
    public function test_the_page_hands_its_video_element_to_the_source(): void {
        [$html, $js] = $this->render('local_example/player', false);
        $this->assertStringContainsString('<video id="videotrack-player"', $html);
        $this->assertStringNotContainsString('<source', $html);
        $this->assertStringNotContainsString(self::VIDEO, $html . $js);
        $this->assertStringContainsString("require(['local_example/player'], function(source) {", $js);
        $this->assertStringContainsString('var isGated = false;', $js);

        [$html, $js] = $this->render('local_example/player', true);
        $this->assertStringContainsString('id="vt-external-consent-gate"', $html);
        $this->assertStringNotContainsString('<source', $html);
        $this->assertStringContainsString('var isGated = true;', $js);
    }
}
