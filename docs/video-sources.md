# Video sources from other plugins

Another plugin can provide a video source: it says which video URLs are its own and plays them in the activity's player.
The student gets the same page, the same controls and the same rules as with any other video.

It needs Moodle 4.4 or later. On older versions, and on a site where no plugin provides a source, nothing in this document
applies.

## A minimal source

The examples are for a plugin called `local_example`.

`db/hooks.php` registers the callback:

```php
$callbacks = [
    [
        'hook' => \mod_videotrack\hook\video_sources::class,
        'callback' => \local_example\hook_callbacks::class . '::add_video_source',
    ],
];
```

`classes/hook_callbacks.php` adds the source. It should do nothing else: when the callback of one plugin fails, every
callback is called again.

```php
public static function add_video_source(\mod_videotrack\hook\video_sources $hook): void {
    $hook->add_source(new video_source());
}
```

`classes/video_source.php` describes it:

```php
class video_source implements \mod_videotrack\local\videosource\source {
    public function claims(string $url): bool {
        return preg_match('~^https://video\.example\.com/watch/[0-9a-z]+$~D', $url) === 1;
    }

    public function player_module(): string {
        return 'local_example/player';
    }

    public function duration(string $url, \context $context): int {
        return 0; // Whole seconds, asked from the service. With 0 the teacher types the duration.
    }

    public function thumbnail_url(string $url, int $cmid): ?\moodle_url {
        return null; // The image of the card on the course page: an address of this site.
    }
}
```

- YouTube, Google Drive and HeyGen URLs are never offered to a source.
- When several sources claim a URL, the first one plays it.
- The class of the source is in the namespace of its plugin, and the player module belongs to the same plugin.
- A source that throws never breaks the page. When it cannot say whether a URL is its own, the activity plays the URL
  itself; a duration or an image it cannot give is treated as unknown. Developers see a debugging message.
- The course page shows the image before the student accepted the notice about external media, so give the address of a
  script or a file of this site, never one of the service.
- The duration of the source is stored over the one typed in the form, because the required percentage is counted on it.
  Answer the real one or 0.

## The player module

`amd/src/player.js` exports one function. It gets the activity's `<video>` element, without a source, and the course module
ID:

```js
export const init = (video, cmid) => {
    // Make this element play the video.
};
```

If the browser can play what your service gives, that is all there is to do:

```js
export const init = async(video, cmid) => {
    video.src = await getSignedAddress(cmid);
};
```

If your service has a player of its own, usually in an iframe, put it over the element and let the element answer for it.
The activity reads and commands these members:

| | |
|---|---|
| Properties | `paused`, `ended`, `seeking`, `duration`, `readyState`, `error`; `currentTime`, `playbackRate` and `muted`, which it also sets |
| Methods | `play()`, `pause()`, `load()` |
| Events | `loadedmetadata`, `play`, `pause`, `timeupdate`, `seeking`, `ratechange`, `ended`, `error` |

`Object.defineProperties()` replaces the properties and the methods on that one element, and `video.dispatchEvent(new
Event('timeupdate'))` sends an event. They mean what they mean in HTML, and four points matter for counting what was
watched:

- `timeupdate` comes several times a second while the video plays, with the true position in `currentTime`.
- Setting `currentTime` moves the video. This is how a student who jumps ahead is taken back, so a late report of the old
  position must not follow it.
- Setting `playbackRate` changes the speed, and `ratechange` comes when the speed changes.
- The student cannot reach other controls that move the video or change its speed.

`play()` may be called before the video is ready. When the activity shows the notice about external media, the module is
loaded only after the student accepted it.

The rules on the server do not depend on the player. When a percentage is required, progress is accepted at the pace of the
clock, whatever a browser reports.

## The activity form, saving and restoring

Moodle has its own callbacks for these, so the activity adds none. A plugin that has to show something in the form, refuse
a video or act when an activity is saved uses `<component>_coursemodule_standard_elements()`,
`<component>_coursemodule_validation()` and `<component>_coursemodule_edit_post_actions()` in its `lib.php`, and checks that
the module is `videotrack`. A `local` plugin that has to act when an activity is restored or duplicated provides
`backup/moodle2/restore_local_<name>_plugin.class.php`.

A web service or a script of the source that hands out a playback address must check for itself that the user may watch the
activity: `require_login()` with the course module, and the capability `mod/videotrack:view`.
