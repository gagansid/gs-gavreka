import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
const source=readFileSync(new URL('../../resources/js/sidebar.js',import.meta.url),'utf8');
function setup(width=1440,saved='252') {
    const style={},attrs={},events={},windowEvents={},documentEvents={},store={};
    let capture=false;
    const handle={dataset:{},setAttribute:(k,v)=>attrs[k]=v,addEventListener:(k,v)=>events[k]=v,setPointerCapture:()=>capture=true,hasPointerCapture:()=>capture,releasePointerCapture:()=>capture=false};
    const window={innerWidth:width,addEventListener:(k,v)=>windowEvents[k]=v};
    const document={body:{style:{setProperty:(k,v)=>style[k]=v},classList:{add(){},remove(){}}},querySelectorAll:()=>[handle],addEventListener:(k,v)=>documentEvents[k]=v};
    vm.runInNewContext(source,{window,document,localStorage:{getItem:()=>saved,setItem:(k,v)=>store[k]=v}});
    return {style,attrs,events,window,windowEvents,documentEvents,store};
}
test('desktop resizing is capped at one quarter and responds to viewport changes',()=>{
    const s=setup();
    s.events.pointerdown({button:0,pointerId:1,preventDefault(){}});
    s.events.pointermove({pointerId:1,clientX:900});
    assert.equal(s.style['--sidebar-width'],'360px');
    s.events.pointerup({pointerId:1});
    assert.equal(s.store['gavreka.sidebar.width'],'360');
    s.window.innerWidth=1024;s.windowEvents.resize();
    assert.equal(s.style['--sidebar-width'],'256px');
    assert.equal(s.attrs['aria-valuemax'],256);
});
test('keyboard resizing supports Home End arrows and mobile uses a drawer',()=>{
    const s=setup();
    const key=k=>s.events.keydown({key:k,preventDefault(){}});
    key('End');assert.equal(s.style['--sidebar-width'],'360px');
    key('Home');assert.equal(s.style['--sidebar-width'],'200px');
    key('ArrowRight');assert.equal(s.style['--sidebar-width'],'216px');
    s.window.innerWidth=390;s.windowEvents.resize();
    assert.equal(s.style['--sidebar-width'],'min(280px, 85vw)');
});
test('persisted excessive widths are clamped and initialization is idempotent',()=>{
    const s=setup(1280,'9999');assert.equal(s.style['--sidebar-width'],'320px');
    const original=s.events.keydown;s.documentEvents['livewire:navigated']();
    assert.equal(s.events.keydown,original);
    s.events.dblclick();assert.equal(s.style['--sidebar-width'],'252px');
});
