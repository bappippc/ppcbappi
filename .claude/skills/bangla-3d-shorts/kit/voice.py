# script.json -> build/voice.wav + timing.json (shot starts and the second each caption word is spoken)
import asyncio, json, subprocess, sys, os, wave
import numpy as np, edge_tts
SR = 48000
if os.environ.get('SSL_CERT_FILE'):  # a proxy with its own certificate (cloud sessions)
    import ssl, edge_tts.communicate as _c; _c._SSL_CTX = ssl.create_default_context(cafile=os.environ['SSL_CERT_FILE'])
cfg = json.load(open('script.json', encoding='utf8')); os.makedirs('build', exist_ok=True)
async def say(i, text, rate):
    f = f'build/line{i}.mp3'; words = []
    c = edge_tts.Communicate(text, cfg['voice'], rate=rate, pitch=cfg.get('pitch', '+0Hz'), boundary='WordBoundary', proxy=os.environ.get('HTTPS_PROXY'))
    with open(f, 'wb') as h:
        async for m in c.stream():
            if m['type'] == 'audio': h.write(m['data'])
            elif m['type'] == 'WordBoundary': words.append((m['offset'] / 1e7, m['duration'] / 1e7, m['text']))
    pcm = subprocess.run(['ffmpeg', '-v', 'error', '-i', f, '-f', 'f32le', '-ac', '1', '-ar', str(SR), '-'], capture_output=True, check=True).stdout
    return np.frombuffer(pcm, np.float32).copy(), words
async def main():
    rate = int(cfg['rate'].strip('%+'))
    for attempt in range(4):
        t, shots, caps, parts = 0.1, [0.0], [], []
        for i, line in enumerate(cfg['lines']):
            chunks = [c.split() for c in line.split('|')]; toks = [w for c in chunks for w in c]
            a, words = await say(i, ' '.join(toks).replace('*', ''), f'+{rate}%')
            loud = np.where(np.abs(a) > 0.012)[0]; s0, s1 = max(0, loud[0] - 900), min(len(a), loud[-1] + 2400); a = a[s0:s1]; L = len(a) / SR
            if len(words) == len(toks): at = [max(0, w[0] - s0 / SR) for w in words]
            else:
                n = np.cumsum([0] + [len(w) + 1 for w in toks]); at = [L * n[k] / n[-1] for k in range(len(toks))]
                print(f'line {i + 1}: {len(words)} spoken words for {len(toks)} written, caption times are estimated')
            if i: shots.append(round(t - 0.05, 3))
            k, starts = 0, []
            for c in chunks: starts.append([[w, round(t + at[k + j], 3)] for j, w in enumerate(c)]); k += len(c)
            caps += starts; parts.append((t, a)); t += L + cfg['gap']
        total = t - cfg['gap'] + cfg['tail']
        print(f'rate +{rate}%: {total:.2f} s')
        if total <= cfg['max']: break
        rate += int(np.ceil((total / cfg['max'] - 1) * 100)) + 3
    else: sys.exit('Too long: shorten the script.')
    total = float(min(cfg['max'], round(np.ceil(total * 30) / 30, 3))); shots.append(total)
    for i in range(len(caps)): caps[i].append(caps[i + 1][0][1] if i + 1 < len(caps) else total)
    out = np.zeros(int(total * SR) + 1, np.float32)
    for s, a in parts: i = int(s * SR); a = a[:len(out) - i]; out[i:i + len(a)] += a
    out *= 0.89 / np.abs(out).max()
    with wave.open('build/voice.wav', 'wb') as w: w.setnchannels(1); w.setsampwidth(2); w.setframerate(SR); w.writeframes((out * 32767).astype('<i2').tobytes())
    json.dump({'total': total, 'shots': shots, 'caps': caps}, open('timing.json', 'w', encoding='utf8'), ensure_ascii=False, indent=1)
    print('shots', shots)
asyncio.run(main())
