---
name: bangla-3d-shorts
description: Master skill that turns any script or topic into a finished vertical Bangla 3D Short in the "taholeki" channel style - game-style 3D shots, every spoken word shown on screen as it is said, matching sound effects, Bangla voiceover, word-by-word captions and music. Use when the user pastes a script and wants a video, gives a topic for a Bangla 3D Short, or asks for a video like the Super Guppy example or "ager moto video".
---

# Bangla 3D Short: script in, video out

Input: a ready script, or only a topic. Output: a 1080x1920 MP4 (up to 58 s) with voice, captions, sound effects and music. Talk to the user in plain Bangla. Don't ask questions unless there is neither a script nor a topic.

**The one rule above all: whatever the voice says is seen happening on screen at that word, and heard with a sound that fits it.** A line with nothing visible, a picture that doesn't match the words, or an action without its sound is a fault to fix.

Read `style-card.md` once. `example/` is a complete working Short (the Super Guppy): match its code patterns and its level of detail.

## 1. Script

**The user gave a script:** keep their words. Only split it into lines (one line = one shot = one visible change, 5 to 12 words). Correct a wrong fact or a line that can't be shown only after telling them. If it runs over 58 s, say so and offer a shorter version.

**Only a topic:** write it in this pattern, speaking to the viewer as the builder ("আপনি"):

1. Hook: a bold request or a silly wrong idea. "একটা সাধারণ প্লেনে আস্ত একটা রকেট তুলতে চান?"
2. "কিন্তু ..." one problem. "তাই ..." one fix. Repeat 2 to 6 times; each fix creates the next problem.
3. One light, funny detail near the end when it fits.
4. "কংগ্রাচুলেশনস! আপনি বানালেন একটা ..."

7 lines is about 19 s, 14 to 16 lines about 50 s. Write numbers as spoken words. Check every number and claim against a reliable source.

Style only: never reuse another channel's script, frames, name, logo or footage. If the user names a video on the same topic, choose a different object or angle.

## 2. Plan before code

Write `plan.md` in the project, one row per line:

| shot | line | key word | what is seen at that word | sound at that word | camera | place |

Every noun that matters is visible; every verb is a movement that starts on its word. For an idea that can't be seen (heat, pressure, radio waves), use glowing rings, rays, arrows, streaks or the scan view.

## 3. Project and voice

    bash SKILL_DIR/kit/make.sh new ~/bangla-3d-shorts/<name>

Work inside that folder. In `script.json`, `lines` holds one string per shot: `|` splits captions (1 to 3 words each), `*word*` puts a key term in the pill. `brand` is the user's channel name: it goes at the top and is printed on the machines; if unknown, leave the placeholder and say so. `voice`: bn-BD-PradeepNeural (male) or bn-BD-NabanitaNeural (female).

Fill in `events.json` (section 5), then:

    bash make.sh voice

This records the voice, writes `timing.json` (shot starts, the second of every word) and mixes the sound. Voice comes first: the animation follows it.

## 4. The 3D world: `example/assets/scene.js`

Rewrite the models and `draw(t)` for the script. Keep the renderer, lights, background shader, reflections, texture makers, rings, wind, scan materials, people, `orbit`, `cue` and the ease helpers.

- **Timing by word:** `cue('ফুলিয়ে', 2)` gives the second, inside shot 2 (counted from 0), when that word is spoken. Start each action there and finish it within about 0.8 s. Never hard-code action times. The start of a word is enough.
- `window.SHOTS` holds the shot starts plus the end. `draw(t)` finds shot `i`, resets everything to its rest state, then poses the shot from `u` (seconds into it) and `k` (0 to 1). Change the `i < 6` limit when the number of shots changes.
- Every frame depends only on `t`: no Math.random, Date.now or timers. Libraries and fonts stay local in `assets/`.
- Background modes: 0 clouds from above, 1 dark scan view, 2 ground with sky. Add new ones (sea, underwater, space, city, workshop) in the shader and as scenery.

What makes it look like the reference:

- **Light:** soft, hazy, slightly warm, muted colours. Never glossy or oversaturated.
- **Camera:** looks down 15 to 25 degrees, long lens, always moving, fast at first and then settling. The subject fills the width and may run off the edge. A new angle in every shot.
- **The back is always full:** hillside, buildings, sea or city behind the subject, slightly blurred. No empty sky or bare floor on the ground.
- **Surfaces:** `skinTex` (panels, rivets, dirt), `noiseTex` ground with stains, faint tyre marks, worn paint and stones, `ribbed` metal. Every material needs a texture or bump map; flat colours look like plastic toys.
- **Detail pass on every object:** lofts and bevels instead of boxes, bands, pipes, vents, hatches, wheel hubs, exhausts, antennas, lights, hazard stripes, the channel name with `decal()`.
- **People:** `person(x, z, facing, pose, seed)` and `poseCrew`, jointed figures with helmet, vest and backpack. Poses: walk, stand, point, signal, push, hips. Put them in ranks or at work near the camera. Change the cloth and helmet for workers, divers or astronauts, and add poses as needed; never fall back to capsule dolls.
- **Signature moves, each at least once in a full-length video:** a panel opens on the inside; rings, rays or white streaks show something invisible; the scan view.
- Keep the top 20 % clear enough for captions and the bottom 20 % free of anything important. A 45-unit object fits whole from the side at a camera distance of about 100; 50 to 85 gives the close look.

## 5. Sound effects: `events.json`

Rows are `[sound, shot, when, gain]`. `when` is the spoken word (`"ফুলিয়ে"`), a word plus seconds (`"ফুলিয়ে+0.75"`), or seconds into the shot. Every visible action gets a row, on the same word as its `cue`. A wrong word stops the mix with a message.

| what happens | sound |
|---|---|
| appears, small thing placed | pop, latch |
| hit, drop, stuck | thud, clank, fail |
| door, arm or panel moves | servo, latch, clank at the end |
| inflates, bends, strains | inflate, stretch |
| building, bolting | hammer, drill |
| vehicle, heavy load, reversing | truck, rumble, beep |
| people walk | steps |
| measure, signal, radar | ping, scan, laser |
| electricity, warning | zap, alarm |
| fire, rocket, explosion | fire, rumble, boom |
| water | splash, bubbles |
| air, flying | wind, and list the shot in `air` for an engine drone |
| "কংগ্রাচুলেশনস!" | chime |

Cuts get a whoosh and the music bed plays by itself. Gains: 0.15 to 0.45, big hits up to 0.9. If nothing in the table fits what is seen, write a new function in `sound.py` and add its name to `FX`.

## 6. Look, fix, render

    bash make.sh stills

Open `renders/sheet.jpg` and really look. Then take stills just after each key word (`bash make.sh stills 3.2,4.1`) and check the plan row by row: is the thing being said visible right now? Also: subject cut off or behind the caption, inside-out dark surfaces (reverse the triangle order), mirrored lettering, floating or poking parts, empty background. Fix and repeat until clean, at least two rounds.

    bash make.sh render

A 19 s video can take 5 to 15 minutes to render: run it in the background. Check frames of the finished MP4 and that it has audio. Give the user the file, a title, description and hashtags in Bangla, and say what you could not verify (you cannot hear the audio).

## Needs

Node 22+, ffmpeg, Python 3. Network: npm, PyPI and speech.platform.bing.com. If the voice host is blocked, ask the user to allow it; don't switch to a silent video without saying so.
