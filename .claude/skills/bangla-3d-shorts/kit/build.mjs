import fs from 'node:fs';
// timing.json (from the voice) or this silent draft. [shot, words, start, end]; *word* sits in the pill
const T = fs.existsSync('timing.json') ? JSON.parse(fs.readFileSync('timing.json','utf8')) : { shots:[0,3.2,5.8,8.8,11,13,16.2,20], caps:[
 [['একটা',.1],['সাধারণ',.5],1.3],[['*প্লেনে*',1.3],['রকেট',1.7],2.2],[['তুলতে',2.2],['চান?',2.6],3.2],
 [['কিন্তু',3.3],['রকেট',3.6],['তো',3.9],4.2],[['পেটের',4.2],['চেয়েও',4.5],4.9],[['মোটা!',4.9],5.8],
 [['তাই',5.9],['পেটটা',6.2],6.8],[['ফুলিয়ে',6.8],['দিন',7.2],7.6],[['বেলুনের',7.6],['মতো।',8],8.8],
 [['এবার',8.9],['রকেট',9.3],9.8],[['ঢুকবে',9.8],['ঠিকই',10.3],11],[['কিন্তু',11.1],['দরজা',11.4],['দিয়ে',11.7],12],[['তো',12],['ঢোকে',12.2],['না!',12.5],13],
 [['তাই',13.1],['পুরো',13.4],['*নাকটাই*',13.8],14.7],[['বানিয়ে',14.7],['দিন',15.1],['দরজা!',15.4],16.2],
 [['কংগ্রাচুলেশনস!',16.3],17.6],[['আপনি',17.6],['বানালেন',17.9],['একটা',18.3],18.6],[['*সুপার',18.6],['গাপ্পি!*',19],20]] };
const html = T.caps.map((c,i)=>{ const e=c.at(-1), w=c.slice(0,-1), s=w[0][1];
  const pill = w.length>1 && w[0][0][0]==='*' && w.at(-1)[0].endsWith('*');
  const sp = w.map(([x,at])=>`<span class="w ${x[0]==='*'&&!pill?'pill':pill?'':'txt'}" data-at="${at}">${x.replaceAll('*','')}</span>`).join('');
  return `  <div id="c${i}" class="clip fill cap" data-start="${s}" data-duration="${(e-s).toFixed(3)}" data-track-index="2" style="z-index:6"><div class="in${pill?' pill':''}">${sp}</div></div>`; }).join('\n');
let h = fs.readFileSync('page.html','utf8').replace('CAPS',html).replace('<script src="assets/scene.js">',`<script>window.SHOTS=${JSON.stringify(T.shots)};window.CUES=${JSON.stringify(T.caps.flatMap((c)=>c.slice(0,-1).map(([w,t])=>[w.replaceAll('*',''),t,Math.max(0,T.shots.findLastIndex((x)=>x<=t))])))};</script>\n<script src="assets/scene.js">`);
h = h.replace(/  document\.querySelectorAll\('\.cap'\).*\n/, `  document.querySelectorAll('.cap').forEach((c) => { tl.fromTo('#' + c.id + ' .in', { scale: 0.88 }, { scale: 1, duration: 0.12, ease: 'power2.out' }, +c.dataset.start);
    c.querySelectorAll('.w').forEach((w, i) => { if (i) tl.fromTo(w, { opacity: 0.38 }, { opacity: 1, duration: 0.08, ease: 'none' }, +w.dataset.at); }); });\n`);
if (T.total) h = h.replaceAll('data-duration="20.000"', `data-duration="${T.total.toFixed(3)}"`).replaceAll('data-duration="20"', `data-duration="${T.total}"`).replace('{ t: 20, duration: 20,', `{ t: ${T.total}, duration: ${T.total},`).replace('19.999', String(T.total - 0.001));
const BRAND = JSON.parse(fs.readFileSync('script.json','utf8')).brand || 'আপনার চ্যানেল', [b1, ...b2] = BRAND.split(' ');
h = h.replace('BRANDHTML', `<b>${b1}</b> ${b2.join(' ')}`).replace('window.SHOTS=', `window.BRAND=${JSON.stringify(BRAND)};window.SHOTS=`);
fs.writeFileSync('example/index.html', h);
