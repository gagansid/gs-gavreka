// Shared visual kit for showcase images: one frame, one device language, small UI primitives.
// Every image is an *illustration* of the product UI with sample data; the frame says so.
import { readFileSync } from 'node:fs';

const logoDir = new URL('../logos/', import.meta.url);
export const logo = (file) => `data:image/svg+xml;base64,${readFileSync(new URL(file, logoDir)).toString('base64')}`;

export const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

export const css = `
*{box-sizing:border-box;margin:0;padding:0}
html,body{width:1600px;height:1000px;overflow:hidden}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Roboto,sans-serif;color:#1e2633;-webkit-font-smoothing:antialiased}
.stage{position:relative;width:1600px;height:1000px;overflow:hidden;background:var(--bg)}
.stage::before{content:'';position:absolute;inset:0;background-image:radial-gradient(rgba(255,255,255,.09) 1px,transparent 1px);background-size:28px 28px;mask-image:linear-gradient(120deg,#000 20%,transparent 75%)}
.glow{position:absolute;border-radius:50%;filter:blur(90px);opacity:.55}
.note{position:absolute;right:40px;bottom:28px;font-size:13px;letter-spacing:.3px;color:rgba(255,255,255,.55)}
.brandmark{position:absolute;left:64px;bottom:28px;display:flex;align-items:center;gap:10px;font-size:14px;font-weight:600;color:rgba(255,255,255,.7)}
.brandmark img{height:22px}
/* cover text column */
.copy{position:absolute;left:96px;top:0;bottom:0;width:540px;display:flex;flex-direction:column;justify-content:center;color:#fff;gap:22px}
.copy .logo{height:46px;align-self:flex-start}
.copy .wordmark{font-size:34px;font-weight:800;letter-spacing:-1px}
.eyebrow{display:inline-flex;align-items:center;gap:10px;font-size:15px;font-weight:600;letter-spacing:2px;text-transform:uppercase;color:var(--accent)}
.eyebrow::before{content:'';width:28px;height:2px;background:var(--accent)}
.copy h1{font-size:56px;line-height:1.06;letter-spacing:-2px;font-weight:800}
.copy p{font-size:22px;line-height:1.5;color:rgba(255,255,255,.78);max-width:520px}
.chips{display:flex;flex-wrap:wrap;gap:10px}
.chip{padding:8px 14px;border:1px solid rgba(255,255,255,.22);border-radius:999px;background:rgba(255,255,255,.07);font-size:15px;font-weight:600;color:#fff}
/* gallery caption */
.caption{position:absolute;left:96px;top:72px;color:#fff;max-width:1100px}
.caption .eyebrow{margin-bottom:14px}
.caption h2{font-size:46px;letter-spacing:-1.4px;font-weight:800;line-height:1.1}
.caption p{margin-top:12px;font-size:20px;color:rgba(255,255,255,.75);max-width:900px;line-height:1.5}
/* devices */
.browser{position:absolute;border-radius:16px;background:#fff;box-shadow:0 40px 90px rgba(5,12,30,.45),0 0 0 1px rgba(255,255,255,.08);overflow:hidden}
.browser .bar{height:44px;display:flex;align-items:center;gap:8px;padding:0 18px;background:#eef1f6;border-bottom:1px solid #e1e5ed}
.browser .bar i{width:12px;height:12px;border-radius:50%;background:#d2d7e1}
.browser .bar i:nth-child(1){background:#ff6058}.browser .bar i:nth-child(2){background:#ffbd2e}.browser .bar i:nth-child(3){background:#28c941}
.browser .url{margin-left:18px;flex:1;max-width:520px;height:26px;border-radius:7px;background:#fff;border:1px solid #e1e5ed;font-size:13px;color:#7e8896;display:flex;align-items:center;padding:0 12px}
.browser .screen{position:absolute;top:44px;left:0;right:0;bottom:0;overflow:hidden;background:#f5f7fb}
.phone{position:absolute;width:360px;height:740px;border-radius:52px;background:#0c111d;padding:14px;box-shadow:0 40px 90px rgba(5,12,30,.5),inset 0 0 0 2px #2b3446}
.phone .screen{position:relative;width:100%;height:100%;border-radius:40px;overflow:hidden;background:#f5f7fb}
.phone .notch{position:absolute;top:12px;left:50%;transform:translateX(-50%);width:110px;height:30px;border-radius:20px;background:#0c111d;z-index:3}
.tablet{position:absolute;border-radius:36px;background:#0c111d;padding:16px;box-shadow:0 40px 90px rgba(5,12,30,.5),inset 0 0 0 2px #2b3446}
.tablet .screen{position:relative;width:100%;height:100%;border-radius:22px;overflow:hidden;background:#f5f7fb}
/* app shell */
.app{display:flex;height:100%;font-size:13px}
.side{width:210px;flex:none;background:var(--side,#2d4282);color:rgba(255,255,255,.75);padding:18px 12px;display:flex;flex-direction:column;gap:4px}
.side .brand{display:flex;align-items:center;gap:8px;color:#fff;font-weight:800;font-size:17px;padding:0 8px 16px}
.side .brand img{height:24px}
.side .group{font-size:10px;letter-spacing:1px;text-transform:uppercase;color:rgba(255,255,255,.45);padding:12px 8px 4px}
.side .item{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px}
.side .item::before{content:'';width:14px;height:14px;border-radius:4px;border:1.6px solid currentColor;opacity:.75}
.side .item.on{background:rgba(255,255,255,.14);color:#fff;box-shadow:inset 3px 0 0 var(--accent)}
.main{flex:1;min-width:0;display:flex;flex-direction:column}
.top{height:52px;flex:none;display:flex;align-items:center;gap:12px;padding:0 22px;background:#fff;border-bottom:1px solid #e6e7eb}
.search{width:240px;height:30px;border-radius:7px;border:1px solid #dcdee3;color:#9aa3b2;font-size:12px;display:flex;align-items:center;padding:0 10px}
.avatar{margin-left:auto;width:30px;height:30px;border-radius:50%;background:var(--side,#2d4282);color:#fff;font-size:11px;font-weight:700;display:grid;place-items:center}
.content{flex:1;padding:20px 22px;display:flex;flex-direction:column;gap:14px;overflow:hidden}
.h{font-size:18px;font-weight:700;color:#1e2633;display:flex;align-items:center;gap:10px}
.h small{font-size:12px;font-weight:500;color:#7e8896}
.grid{display:grid;gap:14px}
.card{background:#fff;border:1px solid #e6e7eb;border-radius:10px;box-shadow:0 2px 4px rgba(30,38,51,.04);overflow:hidden}
.card .ch{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid #eff0f3;font-weight:600;font-size:13px}
.card .cb{padding:14px 16px}
.kpi{padding:14px 16px}.kpi span{font-size:11.5px;color:#7e8896;font-weight:500}.kpi b{display:block;font-size:24px;letter-spacing:-.5px;margin:4px 0 2px}.kpi em{font-style:normal;font-size:11.5px;font-weight:600;color:#0f7a3a}
table{width:100%;border-collapse:collapse;font-size:12.5px}
th{text-align:left;font-weight:600;color:#1e2633;background:#f9fafb;padding:9px 14px;border-bottom:1px solid #e6e7eb;font-size:12px}
td{padding:9px 14px;border-bottom:1px solid #eff0f3;color:#3a4454}
td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
.badge{display:inline-flex;align-items:center;height:20px;padding:0 7px;border-radius:5px;font-size:11px;font-weight:600;border:1px solid}
.b-green{color:#0f7a3a;background:#e9f7ef;border-color:#c9ebd6}.b-amber{color:#9a5b00;background:#fff5e0;border-color:#ffe2a8}.b-blue{color:#1d4ed8;background:#eaf1ff;border-color:#cddcff}.b-gray{color:#5d6878;background:#f3f4f6;border-color:#e3e6ea}.b-red{color:#b42318;background:#fdeceb;border-color:#f8cfcb}.b-navy{color:#2d4282;background:#edf0f8;border-color:#d3daec}
.btn{display:inline-flex;align-items:center;justify-content:center;height:32px;padding:0 14px;border-radius:7px;font-weight:600;font-size:12.5px;background:var(--side,#2d4282);color:#fff}
.btn.ghost{background:#fff;color:#3a4454;border:1px solid #dcdee3}
.field{display:grid;gap:5px}.field label{font-size:11.5px;font-weight:600;color:#3a4454}.field div{height:32px;border:1px solid #dcdee3;border-radius:7px;background:#fff;display:flex;align-items:center;padding:0 10px;color:#3a4454;font-size:12.5px}
.muted{color:#7e8896}
.dot{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px}
`;

export const page = ({ bg, accent, side, body }) => `<!doctype html><html><head><meta charset="utf-8"><style>${css}</style></head>
<body><div class="stage" style="--bg:${bg};--accent:${accent};--side:${side}">${body}</div></body></html>`;

export const browser = ({ x, y, w, h, url, screen, z = 2 }) =>
    `<div class="browser" style="left:${x}px;top:${y}px;width:${w}px;height:${h}px;z-index:${z}"><div class="bar"><i></i><i></i><i></i><div class="url">${esc(url)}</div></div><div class="screen">${screen}</div></div>`;

export const phone = ({ x, y, screen, scale = 1, z = 3 }) =>
    `<div class="phone" style="left:${x}px;top:${y}px;transform:scale(${scale});transform-origin:top left;z-index:${z}"><div class="screen"><div class="notch"></div>${screen}</div></div>`;

export const tablet = ({ x, y, w, h, screen, z = 2 }) =>
    `<div class="tablet" style="left:${x}px;top:${y}px;width:${w}px;height:${h}px;z-index:${z}"><div class="screen">${screen}</div></div>`;

export const shell = ({ brand, logoSrc, items, active, group = 'Menu', title, actions = '', content, initials = 'GS' }) => `
<div class="app"><aside class="side"><div class="brand">${logoSrc ? `<img src="${logoSrc}" alt="">` : esc(brand)}</div><div class="group">${esc(group)}</div>
${items.map((it) => `<div class="item${it === active ? ' on' : ''}">${esc(it)}</div>`).join('')}</aside>
<div class="main"><div class="top"><div class="search">Cari…</div><div class="avatar">${esc(initials)}</div></div>
<div class="content"><div class="h" style="justify-content:space-between"><span>${title}</span><span style="display:flex;gap:8px">${actions}</span></div>${content}</div></div></div>`;

export const kpis = (list) => `<div class="grid" style="grid-template-columns:repeat(${list.length},1fr)">${list
    .map(([label, value, delta]) => `<div class="card kpi"><span>${esc(label)}</span><b>${esc(value)}</b>${delta ? `<em>${esc(delta)}</em>` : ''}</div>`)
    .join('')}</div>`;

export const tableHtml = (head, rows, numeric = []) =>
    `<table><thead><tr>${head.map((c, i) => `<th class="${numeric.includes(i) ? 'num' : ''}">${esc(c)}</th>`).join('')}</tr></thead><tbody>${rows
        .map((r) => `<tr>${r.map((c, i) => `<td class="${numeric.includes(i) ? 'num' : ''}">${c}</td>`).join('')}</tr>`)
        .join('')}</tbody></table>`;

export const badge = (text, tone = 'gray') => `<span class="badge b-${tone}">${esc(text)}</span>`;

/** Line/area chart as inline SVG (sample series). */
export const lineChart = ({ w = 560, h = 180, series, colors, labels = [] }) => {
    const max = Math.max(...series.flat()) * 1.15;
    const step = w / (series[0].length - 1);
    const pts = (s) => s.map((v, i) => `${(i * step).toFixed(1)},${(h - (v / max) * h).toFixed(1)}`).join(' ');
    const grid = [0.25, 0.5, 0.75].map((f) => `<line x1="0" x2="${w}" y1="${h * f}" y2="${h * f}" stroke="#eef0f4"/>`).join('');
    const area = (s, c) => `<polygon points="0,${h} ${pts(s)} ${w},${h}" fill="${c}" opacity=".10"/>`;
    return `<svg viewBox="0 0 ${w} ${h + 22}" width="100%" style="display:block">${grid}${series.map((s, i) => area(s, colors[i]) + `<polyline points="${pts(s)}" fill="none" stroke="${colors[i]}" stroke-width="2.5" stroke-linejoin="round"/>`).join('')}${labels.map((l, i) => `<text x="${(i * (w / (labels.length - 1))).toFixed(0)}" y="${h + 18}" font-size="11" fill="#9aa3b2" text-anchor="${i === 0 ? 'start' : i === labels.length - 1 ? 'end' : 'middle'}">${esc(l)}</text>`).join('')}</svg>`;
};

export const bars = ({ w = 520, h = 160, values, color, labels = [] }) => {
    const max = Math.max(...values) * 1.1;
    const bw = w / values.length;
    return `<svg viewBox="0 0 ${w} ${h + 20}" width="100%" style="display:block">${values.map((v, i) => `<rect x="${(i * bw + bw * 0.18).toFixed(1)}" y="${(h - (v / max) * h).toFixed(1)}" width="${(bw * 0.64).toFixed(1)}" height="${((v / max) * h).toFixed(1)}" rx="4" fill="${color}" opacity="${i === values.length - 1 ? 1 : 0.55}"/>`).join('')}${labels.map((l, i) => `<text x="${(i * bw + bw / 2).toFixed(0)}" y="${h + 16}" font-size="11" fill="#9aa3b2" text-anchor="middle">${esc(l)}</text>`).join('')}</svg>`;
};

export const frame = ({ note = 'Ilustrasi antarmuka · data contoh', mark, brand }) =>
    `<div class="note">${esc(note)}</div><div class="brandmark">${mark ? `<img src="${mark}" alt="">` : ''}${esc(brand)}</div>`;

export const glows = (a, b) =>
    `<div class="glow" style="width:620px;height:620px;right:-140px;top:-180px;background:${a}"></div><div class="glow" style="width:520px;height:520px;left:-160px;bottom:-220px;background:${b}"></div>`;

export const coverCopy = ({ logoSrc, wordmark, eyebrow, title, text, chips }) => `<div class="copy">
${logoSrc ? `<img class="logo" src="${logoSrc}" alt="">` : `<div class="wordmark">${esc(wordmark)}</div>`}
<span class="eyebrow">${esc(eyebrow)}</span><h1>${title}</h1><p>${esc(text)}</p>
<div class="chips">${chips.map((c) => `<span class="chip">${esc(c)}</span>`).join('')}</div></div>`;

export const caption = ({ eyebrow, title, text }) =>
    `<div class="caption"><span class="eyebrow">${esc(eyebrow)}</span><h2>${esc(title)}</h2>${text ? `<p>${esc(text)}</p>` : ''}</div>`;
