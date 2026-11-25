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
test('spa swap preserves head width style, desktop open state, collapsed groups, and scroll position',()=>{
    const style={},documentEvents={},headChildren=[];
    let navScrollTop=140,sidebarOpen=true,cloakRemoved=false,mainOpen=false;
    const collapsedItems={style:{}};
    const openItems={style:{}};
    const groups=[
        {dataset:{groupLabel:'Konten'},classList:{classes:new Set(),add(c){this.classes.add(c);}},querySelector:()=>collapsedItems},
        {dataset:{groupLabel:'Sistem'},classList:{classes:new Set(),add(c){this.classes.add(c);}},querySelector:()=>openItems},
    ];
    const sidebar={
        classList:{contains:c=>c==='fi-sidebar-open'&&sidebarOpen,toggle:(c,v)=>{if(c==='fi-sidebar-open')sidebarOpen=Boolean(v);}},
        removeAttribute:a=>{if(a==='x-cloak')cloakRemoved=true;},
        querySelectorAll:()=>groups,
    };
    const main={classList:{toggle:(c,v)=>{if(c==='fi-main-ctn-sidebar-open')mainOpen=Boolean(v);}}};
    const nav={get scrollTop(){return navScrollTop;},set scrollTop(v){navScrollTop=v;}};
    const head={appendChild:el=>{el.isConnected=true;headChildren.push(el);}};
    const window={innerWidth:1440,addEventListener(){},Alpine:{store:()=>({isOpen:true})}};
    const document={
        head,
        body:{style:{setProperty:(k,v)=>style[k]=v},classList:{add(){},remove(){}}},
        createElement:()=>({id:'',textContent:'',isConnected:false}),
        getElementById:id=>headChildren.find(el=>el.id===id)||null,
        querySelector:sel=>sel==='#fi-main-sidebar'?sidebar:sel==='.fi-main-ctn'?main:sel==='.fi-main-sidebar .fi-sidebar-nav'?nav:null,
        querySelectorAll:()=>[],
        addEventListener:(k,v)=>documentEvents[k]=v,
    };
    vm.runInNewContext(source,{window,document,localStorage:{getItem:k=>k==='gavreka.sidebar.width'?'280':k==='filament:sidebar:collapsed_groups'?'["Konten"]':null,setItem(){}}});
    assert.equal(headChildren.length,1);
    assert.equal(headChildren[0].textContent,':root{--sidebar-width:280px}');
    let onSwap;
    documentEvents['livewire:navigating']({detail:{onSwap:fn=>{onSwap=fn;}}});
    sidebarOpen=false;navScrollTop=0;
    onSwap();
    assert.equal(cloakRemoved,true);
    assert.equal(sidebarOpen,true);
    assert.equal(mainOpen,true);
    assert.equal(navScrollTop,140);
    assert.equal(groups[0].classList.classes.has('fi-collapsed'),true);
    assert.equal(collapsedItems.style.display,'none');
    assert.equal(groups[1].classList.classes.has('fi-collapsed'),false);
    assert.equal(openItems.style.display,undefined);
});
