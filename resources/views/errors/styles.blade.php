{{-- Standalone: no build, settings or database. Values copied from resources/css/public/tokens.css (navy scale for the default brand colour). --}}
*,*::before,*::after{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;min-height:100svh;display:flex;flex-direction:column;font-family:Inter,ui-sans-serif,system-ui,sans-serif;font-size:16px;line-height:1.7;color:#1e2633;background:#fff;-webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}a:focus-visible{outline:2px solid #2d4282;outline-offset:2px;border-radius:4px}
.wrap{width:min(1280px,100% - 80px);margin-inline:auto}
header{border-bottom:1px solid #e3e8ef}header .wrap{display:flex;align-items:center;justify-content:space-between;gap:16px;height:79px}
header img{display:block;width:200px;height:48px}
.back{display:inline-flex;align-items:center;gap:8px;height:40px;font-size:14px;font-weight:600;color:#2d4282}.back:hover{text-decoration:underline;text-underline-offset:4px}
main{flex:1;display:flex;align-items:center;background:#f6f8fc}
main .wrap{display:grid;grid-template-columns:minmax(0,5fr) minmax(0,7fr);gap:64px;align-items:center;padding-block:72px}
.art{position:relative;display:grid;place-items:center;aspect-ratio:1;max-width:360px;width:100%;margin-inline:auto;border-radius:50%;background:radial-gradient(circle at 30% 25%,#2d4282,#141e3b 70%);color:#fff;overflow:hidden}
.art::before{content:'';position:absolute;inset:-1px;background-image:linear-gradient(rgb(255 255 255 / 6%) 1px,transparent 1px),linear-gradient(90deg,rgb(255 255 255 / 6%) 1px,transparent 1px);background-size:32px 32px}
.art::after{content:'';position:absolute;inset:14%;border:1px solid rgb(255 255 255 / 18%);border-radius:50%}
.art img{position:absolute;top:22%;width:56px;height:56px}
.code{position:relative;font:700 clamp(64px,10vw,112px)/1 Montserrat,ui-sans-serif,sans-serif;letter-spacing:-.04em;margin-top:24px}
.eyebrow{display:flex;align-items:center;gap:8px;margin:0 0 12px;font-size:12px;font-weight:600;line-height:1.4;letter-spacing:.08em;text-transform:uppercase;color:#2d4282}
.eyebrow::before{content:'';width:24px;height:1px;background:currentColor}
h1{margin:0;max-width:20ch;font:700 40px/1.2 Montserrat,ui-sans-serif,sans-serif;letter-spacing:-.02em;color:#0f1a33;text-wrap:balance}
.description{max-width:52ch;margin:16px 0 32px;font-size:18px;line-height:1.65;color:#475467}
.actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:40px;padding:0 14px 0 16px;border:1px solid transparent;border-radius:8px;font-size:14px;font-weight:600;line-height:20px;white-space:nowrap}
.btn svg{width:18px;height:18px;flex:none}
.btn-primary{background:#1c2951;color:#fff}.btn-primary:hover{background:#243568}
.btn-secondary{background:#fff;border-color:#cdd5e0;color:#0f1a33}.btn-secondary:hover{background:#f6f8fc;border-color:#a0aac7}
footer{background:#141e3b;color:#c3cad9;font-size:13px}footer .wrap{display:flex;justify-content:space-between;gap:16px;padding-block:20px}
@media (max-width:1024px){.wrap{width:min(1280px,100% - 64px)}main .wrap{gap:40px}h1{font-size:34px}}
@media (max-width:700px),(pointer:coarse){.btn,.back{height:44px}.btn{padding-inline:16px 20px}}
@media (max-width:700px){.wrap{width:calc(100% - 40px)}header .wrap{height:71px}header img{width:176px;height:43px}.back span{display:none}
main .wrap{grid-template-columns:1fr;gap:32px;padding-block:40px 48px}.art{max-width:220px}h1{font-size:30px}.description{font-size:17px}.actions .btn{flex:1 1 100%}footer .wrap{flex-direction:column;gap:4px}}
@media (prefers-reduced-motion:reduce){*{transition:none!important;animation:none!important}}
