---
name: bangla-3d-shorts
description: Makes a finished vertical Bangla 3D science or engineering Short from a topic, with a "build it yourself" script, Three.js game-style 3D shots, word-by-word Bangla captions, Bangla voiceover, sound effects and music. Use when the user gives a topic and asks for a Bangla 3D Short, a "taholeki" style video, "ager moto video", or a video like the Super Guppy example.
---

# Bangla 3D Short

Input: a topic (e.g. "সাবমেরিন কীভাবে ডোবে?"). Output: a 1080x1920 MP4 with voice, captions, effects and music. Talk to the user in Bangla, in plain words. Don't ask questions unless the topic is missing.

Read `style-card.md` once. `example/` is a complete, working Short (the Super Guppy): use it as the pattern for code and quality.

## 1. Facts and script

Check every number and claim against a reliable source first. Then write the script in this pattern, speaking to the viewer as the builder ("আপনি"):

1. Hook: a bold, simple request or a silly wrong idea. "একটা সাধারণ প্লেনে আস্ত একটা রকেট তুলতে চান?"
2. "কিন্তু ..." one problem. "তাই ..." one fix. Repeat 2 to 6 times; each fix creates the next problem.
3. One light, funny detail near the end when it fits.
4. "কংগ্রাচুলেশনস! আপনি বানালেন একটা ..."

One line = one shot = one visible change, 5 to 10 short spoken words. 7 lines is about 19 s; 14 to 16 lines is about 50 s. Write numbers as spoken words. Stay under 58 s.

Style only: never reuse another channel's script, frames, name, logo or footage. If the user names a video on the same topic, choose a different object or angle.

## 2. Project

    bash SKILL_DIR/kit/make.sh new ~/bangla-3d-shorts/<name>

Work inside that folder. In `script.json`, `lines` holds one string per shot: `|` splits captions (1 to 3 words each) and `*word*` puts a key term in the pill. `voice` is bn-BD-PradeepNeural (male) or bn-BD-NabanitaNeural (female). `brand` is the user's channel name: it goes at the top of the frame and is printed on the machines. If unknown, leave the placeholder and say so.

    bash make.sh voice

This records the voice, writes `timing.json` (shot starts, word times) and mixes the sound. Voice comes first: the animation follows it.

## 3. The 3D world: `example/assets/scene.js`

Rewrite the models and `draw(t)` for the topic. Keep the renderer, lights, background shader, skin texture, rings, scan materials, `orbit` and the ease helpers.

- `window.SHOTS` holds the shot starts plus the end. `draw(t)` finds shot `i`, resets everything to its rest state, then poses the shot from `u` (seconds into it) and `k` (0 to 1). The example has 7 shots: change the `i < 6` limit when the count changes.
- Every frame depends only on `t`: no Math.random, Date.now or timers. Libraries and fonts stay local in `assets/`.
- Background modes: 0 clouds from above, 1 dark scan view, 2 ground with sky. Add new ones (sea, space, city) in the shader.
- **Realism is what makes or breaks this style.** Keep and reuse: the painted-sky reflections (`scene.environment`), `skinTex` (panels, rivets, dirt streaks, matching bump and roughness), `noiseTex` ground with tyre marks, stains, worn paint lines and stones, `ribbed` metal, hazy hills. Every new material needs a texture or bump map; plain flat colours look like plastic toys.
- **Detail pass on every object:** lofts and bevels instead of boxes, bands, pipes, hatches, hubs on wheels, exhausts, antennas, flaps, lights, a printed channel name with `decal()`.
- **People:** use `person(x, z, facing, pose, seed)` and `poseCrew`: jointed soldiers with helmet, vest and backpack. Poses: walk, stand, point, signal, push, hips. For other stories change the cloth and helmet materials (worker, astronaut, diver) and add poses; never fall back to capsule dolls. Give them a job in the shot.
- **Framing:** the subject fills the width and may run off the edge; the camera is low and close, moves fast at first and settles.
- Each shot shows exactly what its line says, with one main action finishing before the line ends. The camera never stops, and never repeats the previous angle.
- Use each signature move at least once: a panel opening on the inside, glowing rings or rays showing something invisible, the scan view.
- Portrait is narrow: a 45-unit object fits whole from the side at a camera distance of about 100; 50 to 70 gives the close look. Keep the top 20 % clear for captions and the bottom 20 % free of anything important.

## 4. Sound: `events.json`

`fx` rows are `[name, shot index, seconds into the shot, gain]`; put each on the frame where the thing happens. Names: whoosh, ping, thud, clank, inflate, pop, scan, servo, chime. Cuts get a whoosh by themselves. `air` lists shots with an engine drone. Add new sounds as functions in `sound.py`.

## 5. Look, fix, render

    bash make.sh stills

Open `renders/sheet.jpg` and really look: is the subject cut off, too small or behind the caption? Does the picture match the words? Dark or inside-out surfaces (reverse the triangle order)? Parts floating or poking through? Use `bash make.sh stills 3.2,4.1` for exact moments. Fix and repeat until clean, at least two rounds. Then:

    bash make.sh render

Check frames of the finished MP4 and that it has audio, then give the user the file, the script, and a title, description and hashtags in Bangla. Say what you could not verify (you cannot hear the audio).

## Needs

Node 22+, ffmpeg, Python 3. Network: npm, PyPI and speech.platform.bing.com. If the voice host is blocked, ask the user to allow it; don't switch to a silent video without saying so.
