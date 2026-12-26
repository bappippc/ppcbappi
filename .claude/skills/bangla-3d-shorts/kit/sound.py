# Every sound is synthesised here (no samples, nothing to license). events.json: [[name, second, gain], ...]
import json, wave, numpy as np
SR = 48000; T = json.load(open('timing.json')); N = int(T['total'] * SR); rng = np.random.default_rng(5)
fx = np.zeros((N, 2)); bed = np.zeros((N, 2))
tt = lambda d: np.arange(int(d * SR)) / SR
def band(x, lo, hi):
    F = np.fft.rfft(x); f = np.fft.rfftfreq(len(x), 1 / SR); F *= 1 / (1 + (lo / np.maximum(f, 1)) ** 4) / (1 + (f / hi) ** 4); return np.fft.irfft(F, len(x))
noise = lambda d, lo, hi: (lambda y: y / (np.abs(y).max() + 1e-9))(band(rng.standard_normal(int(d * SR)), lo, hi))
sweep = lambda f: np.sin(2 * np.pi * np.cumsum(f) / SR)
def whoosh(d=0.55): t = tt(d) / d; return (noise(d, 200, 1400) * (1 - t) + noise(d, 900, 5000) * t) * np.sin(np.pi * t ** 0.7) ** 2
def ping(): t = tt(0.9); return (np.sin(2 * np.pi * 1320 * t) + 0.4 * np.sin(2 * np.pi * 1980 * t)) * np.exp(-t * 6)
def thud(): t = tt(0.6); return sweep(45 + 90 * np.exp(-t * 22)) * np.exp(-t * 8) + 0.5 * noise(0.6, 200, 2500) * np.exp(-t * 30)
def clank(): t = tt(0.5); return sum(np.sin(2 * np.pi * f * t) * np.exp(-t * d) for f, d in [(523, 14), (1187, 18), (2093, 24), (3170, 30)]) / 3 + 0.3 * noise(0.5, 1500, 8000) * np.exp(-t * 50)
def inflate(): d = 0.85; t = tt(d); k = t / d; return 0.7 * sweep(120 + 420 * k ** 1.6 + 14 * np.sin(2 * np.pi * 17 * t)) * np.sin(np.pi * k ** 0.6) + 0.5 * noise(d, 600, 5000) * np.sin(np.pi * k)
def pop(): t = tt(0.25); return sweep(300 + 900 * np.exp(-t * 40)) * np.exp(-t * 22)
def scan(): d = 1.5; t = tt(d); return (sweep(300 + 900 * t / d) * 0.5 + np.sin(2 * np.pi * 75 * t)) * (0.6 + 0.4 * np.sin(2 * np.pi * 14 * t)) * np.minimum(1, np.minimum(t * 12, (d - t) * 6))
def servo(d=1.0): t = tt(d); return (0.6 * np.sign(np.sin(2 * np.pi * np.cumsum(170 + 60 * np.sin(np.pi * t / d)) / SR)) * 0.4 + 0.3 * noise(d, 800, 4000)) * np.minimum(1, np.minimum(t * 20, (d - t) * 20))
def chime(): t = tt(1.8); return sum(np.where(t >= a, np.sin(2 * np.pi * f * (t - a)) * np.exp(-np.maximum(t - a, 0) * 3.2), 0) for a, f in [(0, 784), (0.09, 988), (0.18, 1175), (0.27, 1568)]) / 2
env = lambda t, d, a=12, r=6: np.minimum(1, np.minimum(t * a, (d - t) * r))
def steps(d=1.6): y = np.zeros(int(d * SR)); [y.__setitem__(slice(int(k * SR), int(k * SR) + 4800), y[int(k * SR):int(k * SR) + 4800] + noise(0.1, 150, 1800) * np.exp(-tt(0.1) * 45)) for k in np.arange(0, d - 0.12, 0.34)]; return y
def truck(d=1.4): t = tt(d); return (np.sign(np.sin(2 * np.pi * np.cumsum(38 + 22 * np.sin(np.pi * t / d)) / SR)) * 0.35 + noise(d, 60, 700) * 0.6) * env(t, d, 6, 5)
def beep(): t = tt(0.9); return np.sin(2 * np.pi * 1050 * t) * ((t % 0.45) < 0.22) * 0.7
def rumble(d=1.2): t = tt(d); return noise(d, 30, 180) * env(t, d, 5, 3)
def stretch(d=0.7): t = tt(d); return sweep(300 + 260 * (t / d) ** 2 + 60 * np.sin(2 * np.pi * 31 * t)) * (0.5 + 0.5 * np.sin(2 * np.pi * 23 * t)) * env(t, d)
def latch(): t = tt(0.22); return noise(0.22, 1200, 7000) * (np.exp(-t * 70) + 0.8 * np.where(t > 0.09, np.exp(-np.maximum(t - 0.09, 0) * 60), 0))
def hammer(): t = tt(0.4); return sum(np.sin(2 * np.pi * f * t) for f in (820, 2130, 3610)) / 3 * np.exp(-t * 16) + noise(0.4, 800, 5000) * np.exp(-t * 60)
def drill(d=0.9): t = tt(d); return (np.sign(np.sin(2 * np.pi * 210 * t)) * 0.3 + noise(d, 1500, 7000) * 0.6) * env(t, d, 20, 12)
def zap(d=0.5): t = tt(d); return noise(d, 1500, 9000) * (rng.random(len(t)) > 0.4) * (0.5 + 0.5 * np.sign(np.sin(2 * np.pi * 57 * t))) * env(t, d, 40, 6)
def laser(): t = tt(0.4); return sweep(2600 * np.exp(-t * 7) + 250) * np.exp(-t * 7)
def fire(d=1.6): t = tt(d); return (noise(d, 80, 900) + 0.5 * noise(d, 1500, 6000) * (noise(d, 4, 14) > 0.35)) * env(t, d, 5, 3)
def boom(): t = tt(1.8); return sweep(32 + 70 * np.exp(-t * 9)) * np.exp(-t * 2.6) + 0.8 * noise(1.8, 40, 1500) * np.exp(-t * 4)
def splash(): t = tt(0.9); return noise(0.9, 500, 6500) * np.exp(-t * 5) * np.minimum(1, t * 60)
def bubbles(d=1.2): y = np.zeros(int(d * SR)); [y.__setitem__(slice(int(a * SR), int(a * SR) + 3840), y[int(a * SR):int(a * SR) + 3840] + sweep(f + 900 * tt(0.08) / 0.08) * np.exp(-tt(0.08) * 30)) for a, f in zip(np.sort(rng.random(16)) * (d - 0.1), 350 + rng.random(16) * 600)]; return y
def wind(d=1.8): t = tt(d); return noise(d, 200, 1500) * (0.6 + 0.4 * np.sin(2 * np.pi * 0.9 * t)) * env(t, d, 2, 2)
def alarm(d=1.0): t = tt(d); return sweep(700 + 250 * np.sign(np.sin(2 * np.pi * 3 * t))) * env(t, d, 30, 20) * 0.6
def fail(): t = tt(0.6); return np.sign(sweep(np.where(t < 0.25, 220, 165))) * np.exp(-t * 3) * 0.4
FX = {k: v for k, v in dict(globals()).items() if callable(v) and k in "whoosh ping thud clank inflate pop scan servo chime steps truck beep rumble stretch latch hammer drill zap laser fire boom splash bubbles wind alarm fail".split()}
def put(buf, y, at, g, pan=0.0):
    i = max(0, int(at * SR)); y = y[:max(0, N - i)]; buf[i:i + len(y), 0] += y * g * (1 - max(pan, 0)); buf[i:i + len(y), 1] += y * g * (1 + min(pan, 0))
S = T['shots']; ev = json.load(open('events.json'))
def when(shot, at):            # seconds into the shot, or "word" / "word+0.3": the moment it is spoken
    if not isinstance(at, str): return S[shot] + at
    w, _, off = at.partition('+')
    for cap in T['caps']:
        for x, sec in cap[:-1]:
            if x.replace('*', '').startswith(w) and S[shot] <= sec < S[shot + 1]: return sec + float(off or 0)
    raise SystemExit(f'events.json: "{w}" is not in line {shot + 1} of the script')
for name, shot, at, g in ev['fx']: put(fx, FX[name](), when(shot, at), g, 0.25 * (-1) ** shot)
for s in S[1:-1]: put(fx, whoosh(), s - 0.28, 0.30)
for shot in ev['air']:                                       # propeller drone in the flying shots
    d = S[shot + 1] - S[shot]; t = tt(d); y = 0.5 * noise(d, 60, 420) + 0.35 * np.sign(np.sin(2 * np.pi * 62 * t)) * (0.7 + 0.3 * np.sin(2 * np.pi * 20 * t)); put(fx, band(y, 40, 600) * np.minimum(1, np.minimum(t * 8, (d - t) * 8)), S[shot], 0.16)
bpm = 112; b = 60 / bpm; roots = [45, 41, 48, 43]; f0 = lambda m: 440 * 2 ** ((m - 69) / 12)
for q in range(int(T['total'] / b) + 1):
    m = roots[(q // 4) % 4]; t = tt(0.3); put(bed, sweep(48 + 80 * np.exp(-t * 35)) * np.exp(-t * 14), q * b, 0.5)
    t = tt(0.05); put(bed, noise(0.05, 6000, 14000) * np.exp(-t * 90), (q + 0.5) * b, 0.16)
    for e in range(2):
        t = tt(0.26); put(bed, band(np.sign(np.sin(2 * np.pi * f0(m) * t)), 30, 500) * np.exp(-t * 9), (q + e / 2) * b, 0.26)
        t = tt(0.4); n = m + [24, 31, 36, 31, 28 if m in (41, 48, 43) else 27, 31, 36, 31][(q * 2 + e) % 8]; put(bed, np.sin(2 * np.pi * f0(n) * t) * np.exp(-t * 9), (q + e / 2) * b, 0.13, 0.4 * (-1) ** e)
w = wave.open('build/voice.wav'); v = np.frombuffer(w.readframes(N), '<i2') / 32768; v = np.pad(v, (0, N - len(v)))
env = np.convolve(np.abs(v), np.ones(4800) / 4800, 'same'); duck = 1 - 0.55 * np.clip(env / 0.06, 0, 1)
end = np.minimum(1, (N - np.arange(N)) / (0.5 * SR))
mix = v[:, None] * 0.95 + fx * (0.8 * (0.5 + 0.5 * duck))[:, None] + bed * (0.34 * duck * end)[:, None]
mix = np.tanh(mix * 0.95); mix *= 0.93 / np.abs(mix).max()
with wave.open('build/mix.wav', 'wb') as o: o.setnchannels(2); o.setsampwidth(2); o.setframerate(SR); o.writeframes((mix * 32767).astype('<i2').tobytes())
print('build/mix.wav', round(N / SR, 2), 's')
