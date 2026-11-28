import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const source=readFileSync(new URL('../../resources/js/datepicker.js',import.meta.url),'utf8');
function setup(disabled=false, panelOpen=false){
    let handler, clicks=0;
    const trigger={click:()=>clicks++,focus(){},closest:()=>disabled?{}:null,hasAttribute:()=>false};
    const panel=panelOpen?{style:{display:'block'},offsetParent:{}}:{style:{display:'none'},offsetParent:null};
    const wrapper={querySelector:s=>s==='.fi-fo-date-time-picker-trigger'?trigger:(s==='.fi-fo-date-time-picker-panel'?panel:null)};
    const icon={closest:s=>s==='.fi-input-wrp'?wrapper:null};
    const timers=[];
    vm.runInNewContext(source,{document:{addEventListener:(k,v)=>handler=v},setTimeout:f=>timers.push(f)});
    return {click:target=>{handler({target});timers.splice(0).forEach(f=>f());},clicks:()=>clicks,icon};
}
test('calendar icon opens the date picker panel',()=>{
    const s=setup();
    s.click({closest:s2=>s2.includes('suffix')?s.icon:null});
    assert.equal(s.clicks(),1);
});
test('calendar icon does not reopen an already open date picker panel',()=>{
    const s=setup(false,true);
    s.click({closest:s2=>s2.includes('suffix')?s.icon:null});
    assert.equal(s.clicks(),0);
});
test('clicks on interactive buttons inside suffix are ignored',()=>{
    const s=setup();
    s.click({closest:s2=>s2==='button, a'?{}:(s2.includes('suffix')?s.icon:null)});
    assert.equal(s.clicks(),0);
});
test('other clicks and disabled pickers are ignored',()=>{
    const s=setup();
    s.click({closest:()=>null});
    assert.equal(s.clicks(),0);
    const d=setup(true);
    d.click({closest:x=>d.icon});
    assert.equal(d.clicks(),0);
});
