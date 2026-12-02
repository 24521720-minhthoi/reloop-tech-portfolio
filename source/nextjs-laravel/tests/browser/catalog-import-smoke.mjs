import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {existsSync,mkdtempSync,writeFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';

const base=process.env.FRONTEND_URL||'http://127.0.0.1:3000';
const chrome=process.env.CHROME_PATH||'C:/Program Files/Google/Chrome/Application/chrome.exe';
assert(existsSync(chrome),'Chrome is required');
const profile=mkdtempSync(join(tmpdir(),'reloop-import-'));
const port=19347;
const browser=spawn(chrome,['--headless=new','--no-first-run','--no-default-browser-check','--disable-background-networking','--no-proxy-server',`--remote-debugging-port=${port}`,`--user-data-dir=${profile}`,'about:blank'],{windowsHide:true,stdio:'ignore'});
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const pending=new Map();let seq=0,socket;const exceptions=[];
function send(method,params={}) { const id=++seq;return new Promise((resolve,reject)=>{const timer=setTimeout(()=>{pending.delete(id);reject(Error(method+' timeout'));},30000);pending.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));}); }
async function evaluate(expression) {const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(r.exceptionDetails.exception?.description||r.exceptionDetails.text);return r.result.value;}
async function waitFor(expression,label=expression) {const deadline=Date.now()+30000;while(Date.now()<deadline){if(await evaluate(`Boolean(${expression})`))return;await pause(150);}throw Error('Timeout: '+label);}
async function navigate(path){let result=await send('Page.navigate',{url:base+path});if(result.errorText==='net::ERR_ABORTED'){await pause(500);result=await send('Page.navigate',{url:base+path});}if(result.errorText)throw Error('Navigation failed: '+result.errorText+' '+await evaluate('location.href'));await waitFor(`location.href===${JSON.stringify(base+path)} && document.readyState==='complete'`);}
async function fill(selector,value){await evaluate(`(()=>{const e=document.querySelector(${JSON.stringify(selector)});const p=e.tagName==='SELECT'?HTMLSelectElement.prototype:HTMLInputElement.prototype;Object.getOwnPropertyDescriptor(p,'value').set.call(e,${JSON.stringify(value)});e.dispatchEvent(new Event('input',{bubbles:true}));e.dispatchEvent(new Event('change',{bubbles:true}));})()`);}
async function click(text){await evaluate(`(()=>{const e=[...document.querySelectorAll('button')].find(e=>e.textContent.trim()===${JSON.stringify(text)});if(!e||e.disabled)throw Error('Button unavailable');e.click();})()`);}

try {
  let targets;
  for(let i=0;i<60;i++){try{targets=await(await fetch(`http://127.0.0.1:${port}/json`)).json();break;}catch{await pause(100);}}
  assert(targets?.length,'Chrome did not start');
  const target=targets.find(t=>t.type==='page');assert(target,'No Chrome page');
  socket=new WebSocket(target.webSocketDebuggerUrl);await new Promise((r,j)=>{socket.addEventListener('open',r,{once:true});socket.addEventListener('error',j,{once:true});});
  socket.addEventListener('message',event=>{const message=JSON.parse(event.data);if(message.id){const item=pending.get(message.id);if(!item)return;clearTimeout(item.timer);pending.delete(message.id);message.error?item.reject(Error(message.error.message)):item.resolve(message.result);}if(message.method==='Runtime.exceptionThrown')exceptions.push(message.params.exceptionDetails.exception?.description||message.params.exceptionDetails.text);});
  await send('Page.enable');await send('Runtime.enable');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
  await navigate('/login');
  assert(await evaluate(`(async()=>{const response=await fetch('/api/auth/login',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({email:'admin@reloop.vn',password:'12345678'})});const payload=await response.json();if(!payload.success)return false;localStorage.setItem('reloop_access_token',payload.data.access_token);localStorage.setItem('reloop_user',JSON.stringify(payload.data.user));return true;})()`),'Admin login failed');
  await navigate('/admin/imports');await waitFor('document.querySelector(".import-table tbody tr")');
  assert.equal(await evaluate('document.querySelectorAll(".admin-sidebar").length'),1,'Admin frame must not be nested');
  assert.equal(await evaluate('document.querySelector(".import-metrics strong").textContent'),'500');
  await send('DOM.enable');const document=await send('DOM.getDocument');const file=await send('DOM.querySelector',{nodeId:document.root.nodeId,selector:'input[type=file]'});
  await send('DOM.setFileInputFiles',{nodeId:file.nodeId,files:[resolve('v2/products-reloop-500-v2.csv')]});
  await waitFor('[...document.querySelectorAll("button")].some(e=>e.textContent.includes("Xem trước CSV")&&!e.disabled)');await click('Xem trước CSV');
  await waitFor('document.body.textContent.includes("File này đã được nhập trước đó")');
  await fill('.import-filters select','REVIEW');await waitFor('document.querySelectorAll(".import-table tbody tr").length===2');
  assert(await evaluate('document.querySelector(".import-table").textContent.includes("Huawei")'));
  await evaluate('document.querySelector(".import-text-button").click()');await waitFor('document.querySelector("[role=dialog]")');
  assert(await evaluate('document.querySelector("[role=dialog]").textContent.includes("SCREEN_CONFLICT")'));
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape'});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape'});await waitFor('!document.querySelector("[role=dialog]")');
  await fill('.import-filters select','READY');await fill('.import-filters input','Nokia');await evaluate('document.querySelector(".import-filters").requestSubmit()');
  await waitFor('document.querySelector(".import-table")?.textContent.includes("0.125 GB")');
  let screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-import-desktop.png',Buffer.from(screenshot.data,'base64'));
  await click('Catalog nguồn');await fill('.import-filters input','Samsung');await evaluate('document.querySelector(".import-filters").requestSubmit()');await waitFor('document.querySelector(".import-table")?.textContent.includes("Samsung")');
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await pause(300);
  assert(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Mobile body overflows');
  screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-import-mobile.png',Buffer.from(screenshot.data,'base64'));
  const response=await fetch(base+'/api/catalog/listings');const catalog=(await response.json()).data;const item=catalog.find(p=>p.is_demo&&p.gallery_urls?.length>1&&p.device_unit?.product_model?.brand?.name==='Samsung');assert(item,'Imported Samsung demo with gallery is missing');
  await evaluate('localStorage.removeItem("reloop_access_token");localStorage.removeItem("reloop_user")');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});await navigate('/products/'+item.listing_id);await waitFor('document.querySelector(".product-detail-information h1")');
  assert(await evaluate('document.body.textContent.includes("Thông số kỹ thuật")'));
  assert(await evaluate('!(/demo|mẫu test|chưa phân hạng/i.test(document.querySelector("main").textContent))'));
  assert(await evaluate(`document.querySelector('.gear-selector').textContent.includes(${JSON.stringify(item.grade_label_vn)})`));
  assert(await evaluate(`document.querySelector('.product-detail-facts').textContent.includes(${JSON.stringify(item.grade_label_vn)})`));
  assert(await evaluate('[...document.querySelectorAll("button")].some(e=>e.textContent==="Thêm vào giỏ"&&!e.disabled)'));
  assert(await evaluate('document.querySelector("#device-passport").textContent.includes("Chờ cập nhật")'));
  await waitFor('document.querySelector(".product-detail-gallery img")?.complete && document.querySelector(".product-detail-gallery img")?.naturalWidth>0','product photo loaded');
  assert.equal(await evaluate('document.querySelectorAll(".product-media>.product-gallery-thumbnails button").length'),item.gallery_urls.length);
  await evaluate('document.querySelector(".product-media>.product-gallery-thumbnails button:nth-child(2)").click()');
  await waitFor(`document.querySelector('.product-detail-gallery img')?.getAttribute('src')===${JSON.stringify(item.gallery_urls[1])}`);
  await evaluate('document.querySelector(".product-gallery-open").click()');await waitFor('document.querySelector(".product-gallery-dialog[role=dialog]")');
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowLeft',code:'ArrowLeft'});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowLeft',code:'ArrowLeft'});
  await waitFor(`document.querySelector('.product-gallery-large img')?.getAttribute('src')===${JSON.stringify(item.gallery_urls[0])}`);
  await waitFor('document.querySelector(".product-gallery-large img")?.complete && document.querySelector(".product-gallery-large img")?.naturalWidth>0');
  assert(await evaluate('(()=>{const box=document.querySelector(".product-gallery-large").getBoundingClientRect();const img=document.querySelector(".product-gallery-large img").getBoundingClientRect();const modal=document.querySelector(".product-gallery-dialog");return img.height<=box.height+1&&modal.scrollHeight<=modal.clientHeight+1;})()'),'Lightbox image must fit without clipping thumbnails');
  const lightbox=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-product-lightbox.png',Buffer.from(lightbox.data,'base64'));
  await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape'});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape'});
  await waitFor('!document.querySelector(".product-gallery-dialog")');
  await waitFor('document.activeElement===document.querySelector(".product-gallery-open")','Gallery focus restored');
  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await pause(150);
  assert(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Gallery overflows mobile viewport');
  await evaluate('document.querySelector(".product-detail-gallery .is-next").click()');await waitFor('document.querySelector(".product-gallery-counter").textContent.startsWith("2")');
  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1050,deviceScaleFactor:1,mobile:false});
  await evaluate('document.querySelector(".product-detail-gallery .is-prev").click()');
  await waitFor('document.querySelector(".product-detail-gallery img")?.complete && document.querySelector(".product-detail-gallery img")?.naturalWidth>0','selected photo loaded');
  screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-import-product.png',Buffer.from(screenshot.data,'base64'));
  const grouped=catalog.find(p=>new Set(catalog.filter(x=>x.model_id===p.model_id).map(x=>x.grade_code)).size>1);assert(grouped,'No model with grade choices');
  await navigate('/products/'+grouped.listing_id);await waitFor('document.querySelectorAll(".gear-grade-heading").length>1');
  assert(await evaluate('!(/demo|mẫu test|chưa phân hạng/i.test(document.querySelector(".gear-selector").textContent))'));
  screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-grade-options.png',Buffer.from(screenshot.data,'base64'));
  await navigate('/grading');await waitFor('document.querySelectorAll(".discovery-card-grid h2").length===4');
  const guideLabels=await evaluate('[...document.querySelectorAll(".discovery-card-grid h2")].map(e=>e.textContent)');
  assert(guideLabels.includes(item.grade_label_vn),'Product label must match grading guide');
  await navigate('/');await waitFor('document.querySelector(".home-community")');
  const highlightResponse=await fetch(base+'/api/reviews/highlights');const highlightData=(await highlightResponse.json()).data;
  const showcaseResponse=await fetch(base+'/api/reviews/showcase');const showcaseData=(await showcaseResponse.json()).data;
  if(!highlightData.reviews.length&&showcaseData.enabled){
    await waitFor(`document.querySelectorAll('.home-feedback-card').length===${showcaseData.reviews.length}`);
    assert(await evaluate('!(/demo|mẫu test|đã mua hàng|Ban biên tập/i.test(document.querySelector(".home-community").textContent))'));
    assert.equal(await evaluate(`document.querySelectorAll('.home-feedback-card[data-verified-purchase="false"]').length`),8);
    assert(await evaluate('document.querySelector(".home-feedback-summary").textContent.includes("4,8")'));
    await evaluate('document.querySelector(".home-community").scrollIntoView({block:"start"})');await pause(200);
    await waitFor(`!document.querySelector('button[aria-label="Đánh giá tiếp theo"]').disabled`);
    await evaluate(`document.querySelector('button[aria-label="Đánh giá tiếp theo"]').click()`);
    await waitFor('document.querySelector(".home-feedback-rail").scrollLeft>30');
    await waitFor(`!document.querySelector('button[aria-label="Đánh giá trước"]').disabled`);
    await evaluate(`document.querySelector('button[aria-label="Đánh giá trước"]').click()`);
    await waitFor('document.querySelector(".home-feedback-rail").scrollLeft<3');
    screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-home-feedback.png',Buffer.from(screenshot.data,'base64'));
    await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await pause(150);
    await evaluate('document.querySelector(".home-community").scrollIntoView({block:"start"})');await pause(150);
    assert(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Home feedback overflows mobile');
    screenshot=await send('Page.captureScreenshot',{format:'png'});writeFileSync('storage/logs/reloop-home-feedback-mobile.png',Buffer.from(screenshot.data,'base64'));
  }
  assert.equal(exceptions.length,0,exceptions.join('\n'));
  console.log('PASS: CSV import, source catalog, desktop/mobile gallery, thumbnail selection, zoom, keyboard navigation, focus restoration and purchase controls. No browser exceptions.');
} finally {
  socket?.close();browser.kill();await pause(500);
  try{rmSync(profile,{recursive:true,force:true,maxRetries:3,retryDelay:100});}catch{}
}
