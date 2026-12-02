// Run against a running Next.js server: node tests/browser/storefront-smoke.mjs
// Uses an isolated headless Chrome profile and in-browser API fixtures; PHP tests verify persistence.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import assert from 'node:assert/strict';

const base = process.env.FRONTEND_URL || 'http://127.0.0.1:3000';
const chrome = process.env.CHROME_PATH || ['C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].find(existsSync);
assert(chrome, 'Set CHROME_PATH to your Chrome executable');
const port = 19333;
const profile = mkdtempSync(join(tmpdir(), 'reloop-browser-'));
const evidencePath=join(profile,'condition.png');
writeFileSync(evidencePath,Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=','base64'));
const browser = spawn(chrome, ['--headless=new', '--no-first-run', '--no-default-browser-check', '--disable-background-networking', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank'], { windowsHide: true, stdio: 'ignore' });
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
let seq = 0;
const pending = new Map();
const exceptions = [];
function send(method, params = {}) {
  const id = ++seq;
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => { pending.delete(id); reject(Error(`CDP timeout: ${method}`)); }, 20000);
    pending.set(id, { resolve, reject, timer });
    socket.send(JSON.stringify({ id, method, params }));
  });
}
async function evaluate(expression) {
  const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  if (result.exceptionDetails) throw Error(result.exceptionDetails.text + ': ' + result.exceptionDetails.exception?.description);
  return result.result.value;
}
async function waitFor(expression, label = expression) {
  const end = Date.now() + 20000;
  while (Date.now() < end) {
    if (await evaluate(expression)) return;
    await pause(150);
  }
  throw Error('UI timeout: ' + label);
}
async function navigate(path) {
  await send('Page.navigate', { url: base + path });
  await waitFor('document.readyState === "complete"');
}
async function fill(selector,value) {
  await evaluate(`(() => { const e=document.querySelector(${JSON.stringify(selector)}); if(!e) throw Error('Missing field'); const prototype=e.tagName==='TEXTAREA'?HTMLTextAreaElement.prototype:e.tagName==='SELECT'?HTMLSelectElement.prototype:HTMLInputElement.prototype; Object.getOwnPropertyDescriptor(prototype,'value').set.call(e,${JSON.stringify(value)}); e.dispatchEvent(new Event('input',{bubbles:true})); e.dispatchEvent(new Event('change',{bubbles:true})); })()`);
}
async function fillLabel(text,value) {
  const selector=await evaluate(`(() => { const label=[...document.querySelectorAll('main label')].find(e=>e.textContent.trim().startsWith(${JSON.stringify(text)})); const e=label?.querySelector('input:not([type=radio]),textarea,select'); if(!e) throw Error('Missing label '+${JSON.stringify(text)}); e.dataset.smokeField='active'; return '[data-smoke-field="active"]'; })()`);
  await fill(selector,value);await evaluate('document.querySelector("[data-smoke-field]").removeAttribute("data-smoke-field")');
}
async function click(text) {
  const result = await evaluate(`(() => { const element = [...document.querySelectorAll('button,a')].find(e => e.textContent.includes(${JSON.stringify(text)})); if (!element || element.disabled) return false; element.click(); return true; })()`);
  assert(result, 'Missing enabled button/link: ' + text);
}

try {
  let target;
  for (let i = 0; i < 100; i++) {
    try {
      const pages = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
      target = pages.find(page => page.type === 'page');
      if (target) break;
    } catch {}
    await pause(100);
  }
  assert(target, 'Chrome did not start');
  socket = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
  socket.onmessage = event => {
    const message = JSON.parse(event.data);
    if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails);
    const entry = pending.get(message.id);
    if (!entry) return;
    clearTimeout(entry.timer); pending.delete(message.id);
    if (message.error) entry.reject(Error(message.error.message)); else entry.resolve(message.result);
  };
  await send('Page.enable'); await send('Runtime.enable');
  await send('Browser.setDownloadBehavior', { behavior: 'deny' });
  await send('Page.addScriptToEvaluateOnNewDocument', { source: `(() => {
    const buyerId='55555555-5555-4555-8555-555555555555',deviceId='66666666-6666-4666-8666-666666666666',listingId='11111111-1111-4111-8111-111111111111',orderId='77777777-7777-4777-8777-777777777777',payoutId='88888888-8888-4888-8888-888888888888';
    const now=new Date().toISOString();
    const buyer={user_id:buyerId,full_name:'Khách kiểm thử',email:'buyer@example.test',phone:'0901234567',status:'ACTIVE',created_at:now,roles:[{role_code:'BUYER',role_name:'Khách hàng'}],orders_count:1,trade_in_requests_count:1};
    const initial={requests:[],users:[buyer],products:[{listing_id:listingId,device_unit_id:deviceId,title:'iPhone 13 kiểm thử',price:9000000,status:'ACTIVE',grade_label_vn:'99% Like New',image_url:'/images/editorial/phone.jpg',created_at:now,device_unit:{product_model:{model_name:'iPhone 13',brand:{name:'Apple'}}}}],devices:[{device_unit_id:deviceId,physical_status:'IN_STOCK',ownership_status:'COMPANY',created_at:now,product_model:{model_name:'iPhone 13',brand:{name:'Apple'}},identifiers:[{serial_number:'SERIAL-TEST-001'}],passport:{status:'VERIFIED',versions:[{version_number:1,snapshot_data:{grade_code:'GRADE_A_PLUS',acquired_price:7000000,device_passport_code:'PASS-TEST'},status:'ACTIVE'}]},listings:[]}],orders:[{order_id:orderId,status:'PAID',total_amount:9000000,created_at:now,buyer,items_count:1,items:[{order_item_id:'ITEM-1',product_name:'iPhone 13 kiểm thử',unit_price:9000000,serial_number:'SERIAL-TEST-001',device_passport_code:'PASS-TEST'}],payments:[{payment_id:'PAY-1',status:'PAID',total_amount:9000000,transactions:[]}]}],models:[{model_id:1,model_name:'iPhone 13',device_units_count:1,brand:{name:'Apple'},category:{name:'Điện thoại'}}],settings:{store_name:'ReLoop Tech',support_email:'',support_phone:'',drop_off_address:'',packing_instructions:'Đóng gói chống sốc.'},payouts:[{beneficiary_ready:true,bank_summary:"Vietcombank · ****7890",details_version:1,payout_id:payoutId,amount:7000000,status:'PENDING',created_at:now,acquisition:{valuation:{inspection:{trade_in_request:{request_id:'TRADE-TEST',tracking_code:'RLT-SP-TEST',user:buyer,product_model:{model_name:'iPhone 13'}}}}}}]};
    const nativeFetch=window.fetch.bind(window);
    window.fetch=async(input,options={})=>{
      const url=new URL(typeof input==='string'?input:input.url,location.href);if(!url.pathname.startsWith('/api/'))return nativeFetch(input,options);
      const state=JSON.parse(sessionStorage.getItem('admin-smoke')||JSON.stringify(initial));
      const body=options.body instanceof FormData?Object.fromEntries([...options.body.entries()].map(([k,v])=>[k,v instanceof File?v.name:v])):options.body?JSON.parse(options.body):{};
      const path=url.pathname.slice(4);state.requests.push({path,body,method:options.method||'GET'});
      let data=null,status=200,message='OK';
      const page=items=>({data:items,current_page:1,last_page:1,total:items.length,from:items.length?1:null,to:items.length,per_page:20});
      const roleCodes=JSON.parse(localStorage.getItem('reloop_user')||'{}').roles||['ADMIN'];
      if(path==='/auth/login')data={access_token:'smoke-token',user:{full_name:'Admin kiểm thử',email:'admin@example.test',roles:['ADMIN']}};
      else if(path==='/auth/profile')data={user_id:'99999999-9999-4999-8999-999999999999',full_name:'Admin kiểm thử',email:'admin@example.test',roles:roleCodes};
      else if(path==='/auth/logout')data=null;
      else if(path==='/admin/workspace/overview'){
        const days=Number(url.searchParams.get('days')||30);const daily=Array.from({length:days},(_,i)=>({date:new Date(Date.now()-(days-i-1)*86400000).toISOString().slice(0,10),revenue:i===days-1?9000000:0,orders:i===days-1?1:0,refunds:0}));
        data={days,revenue:9000000,refunds:0,net_revenue:9000000,paid_orders:1,average_order:9000000,total_orders:state.orders.length,total_customers:state.users.length,active_listings:state.products.filter(p=>p.status==='ACTIVE').length,stock_devices:state.devices.filter(d=>d.physical_status==='IN_STOCK').length,tasks:{unfulfilled_orders:1,pending_payouts:1,pending_intake:1,awaiting_inspection:0,pending_returns:0},daily,recent_orders:state.orders,order_statuses:[{status:'PAID',total:1}]};
      }
      else if(path==='/admin/workspace/orders'){const q=url.searchParams.get('q')||'';data=page(state.orders.filter(o=>!q||JSON.stringify(o).includes(q)));}
      else if(path.startsWith('/admin/workspace/orders/')&&path.endsWith('/fulfillment')){const o=state.orders[0];const events=o.fulfillment?.events||[];o.fulfillment={...o.fulfillment,...body,events:[...events,{status:body.status,note:body.note,actor:'Admin kiểm thử',at:now}]};data=o.fulfillment;}
      else if(path.startsWith('/admin/workspace/orders/'))data={order:state.orders[0],returns:[]};
      else if(path==='/admin/workspace/products')data=page(state.products.filter(p=>!url.searchParams.get('status')||p.status===url.searchParams.get('status')));
      else if(path.startsWith('/admin/workspace/products/')){Object.assign(state.products.find(p=>p.listing_id===path.split('/').pop()),body);data=state.products[0];}
      else if(path==='/admin/workspace/photos')data={image_url:'/images/editorial/phone.jpg'};
      else if(path==='/admin/workspace/inventory')data=page(state.devices);
      else if(path.startsWith('/admin/listings/')&&path.endsWith('/publish')){state.devices[0].physical_status='AVAILABLE';data={...state.products[0],...body,status:'ACTIVE'};state.devices[0].listings=[data];state.products[0]=data;}
      else if(path==='/admin/workspace/catalog')data={models:state.models,brands:[{brand_id:1,name:'Apple'}],categories:[{category_id:1,name:'Điện thoại'}],roles:[{role_code:'BUYER',role_name:'Khách hàng'},{role_code:'ADMIN',role_name:'Quản trị viên'},{role_code:'INSPECTOR',role_name:'Kiểm định viên'}]};
      else if(path==='/admin/product-models'){data={...body,model_id:2,device_units_count:0,brand:{name:'Apple'},category:{name:'Điện thoại'}};state.models.push(data);}
      else if(path==='/admin/workspace/customers')data=page(state.users);
      else if(path.startsWith('/admin/workspace/customers/')){if(options.method==='PATCH'){Object.assign(state.users[0],body,{roles:body.roles.map(role_code=>({role_code,role_name:role_code}))});data=state.users[0];}else data={user:state.users[0],orders:state.orders,trade_ins:[]};}
      else if(path.startsWith('/admin/payouts/')&&!path.endsWith('/reconcile')){const p=state.payouts[0];if(path.endsWith('/prepare'))p.status='PROCESSING';data={payout:p,beneficiary:{bank_name:'Vietcombank',bank_bin:'970436',account_number:'1234567890',account_name:'SELLER TEST'},can_prepare:p.status==='PENDING',can_reconcile:p.status==='PROCESSING',preparation_token:'99999999-9999-4999-8999-999999999999',transfer_reference:'RP0123456789abcdefabcd',qr_code:p.status==='PROCESSING'?'TEST-QR-PAYOUT':null,missing_details:false,events:[]};}
      else if(path==='/admin/payouts')data=state.payouts.filter(p=>!url.searchParams.get('status')||p.status===url.searchParams.get('status'));
      else if(path.startsWith('/admin/payouts/')&&path.endsWith('/reconcile')){Object.assign(state.payouts[0],{status:'PAID_OUT',payment_reference:body.payment_reference,paid_at:now});data={payout:state.payouts[0]};}
      else if(path==='/admin/workspace/settings'){if(options.method==='PUT')state.settings=body;data=state.settings;}
      else if(path==='/store/settings')data=state.settings;
      else if(path==='/catalog/listings')data=state.products.filter(p=>p.status==='ACTIVE');
      else if(path==='/admin/workspace/returns')data=page([]);
      else if(path==='/operations/trade-in')data=[];
      else if(path==='/operations/grading-policies')data=[{policy_id:1,grade_code:'GRADE_A_PLUS',grade_label_vn:'99% Like New'}];
      else {status=404;message='Unexpected admin API: '+path;}
      sessionStorage.setItem('admin-smoke',JSON.stringify(state));return new Response(JSON.stringify({success:status<400,message,data,errors:null}),{status,headers:{'Content-Type':'application/json'}});
    };
    const nativeObjectUrl=URL.createObjectURL.bind(URL);URL.createObjectURL=blob=>{blob.text().then(text=>{window.adminCsv=text;});return nativeObjectUrl(blob);};
  })();` });

  await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1040,deviceScaleFactor:1,mobile:false});
  await navigate('/login');await pause(600);await fill('#email','admin@example.test');await fill('#password','12345678');await evaluate('document.querySelector("form").requestSubmit()');
  await waitFor('location.pathname === "/admin" && document.querySelectorAll(".admin-metric").length === 4');
  assert.equal(await evaluate('document.querySelectorAll(".store-cart,.store-search").length'),0);
  assert(await evaluate('["/admin/payouts","/admin/payments"].every(href=>[...document.querySelectorAll(".admin-sidebar nav a")].some(a=>a.getAttribute("href")===href))'));
  assert(await evaluate('["/admin/articles","/admin/advice"].every(href=>[...document.querySelectorAll(".admin-sidebar nav a")].some(a=>a.getAttribute("href")===href))'));
  let screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-admin-fixture.png',Buffer.from(screenshot.data,'base64'));
  console.log('PASS admin login redirect and dedicated navigation');

  await navigate('/admin/orders');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('#77777777');
  await waitFor('document.body.innerText.includes("Xác nhận đã bàn giao vận chuyển")');
  await fill('input[name=carrier]','Test carrier');await fill('input[name=tracking_code]','TRACK-TEST-001');await fill('textarea[name=delivery_address]','Địa chỉ giao hàng đã xác minh');await fill('textarea[name=note]','Đã xác minh biên nhận bàn giao');await click('Xác nhận đã bàn giao vận chuyển');
  await waitFor('document.body.innerText.includes("Xác nhận khách đã nhận hàng")');await fill('textarea[name=note]','Đã đối chiếu bằng chứng khách nhận hàng');await click('Xác nhận khách đã nhận hàng');
  await waitFor('JSON.parse(sessionStorage.getItem("admin-smoke")).orders[0].fulfillment.status === "DELIVERED"');
  console.log('PASS order detail, verified shipment and delivery');

  await navigate('/admin/products');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('Chỉnh sửa');await fill('input[name=title]','iPhone 13 đã cập nhật');await fill('input[name=price]','8500000');await fill('select[name=status]','HIDDEN');await click('Lưu sản phẩm');await waitFor('document.body.innerText.includes("Đã lưu thông tin sản phẩm")');
  assert.equal(await evaluate('JSON.parse(sessionStorage.getItem("admin-smoke")).products[0].status'),'HIDDEN');
  console.log('PASS product editing, pricing and visibility');

  await navigate('/admin/inventory');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('Hồ sơ / đăng bán');await fill('input[name=price]','9500000');
  const doc=await send('DOM.getDocument');const input=await send('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'input[type=file]'});await send('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[evidencePath]});
  await waitFor('document.querySelector("input[name=image_url]")?.value === "/images/editorial/phone.jpg"');await click('Đăng bán lên cửa hàng');await waitFor('document.body.innerText.includes("Đã đăng bán thiết bị lên cửa hàng")');
  assert(await evaluate('JSON.parse(sessionStorage.getItem("admin-smoke")).requests.some(r=>r.path.endsWith("/publish")&&r.body.image_url==="/images/editorial/phone.jpg"&&r.body.price===9500000)'));
  console.log('PASS inventory passport, photo upload and publication');

  await navigate('/admin/customers');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('Hồ sơ & quyền');await waitFor('!!document.querySelector(".admin-permission-form")');
  await fill('select[name=status]','BLOCKED');await evaluate('document.querySelector("input[name=roles][value=BUYER]").click();document.querySelector("input[name=roles][value=INSPECTOR]").click()');await click('Lưu quyền & trạng thái');await waitFor('document.body.innerText.includes("Các phiên cũ đã kết thúc")');
  assert(await evaluate('JSON.parse(sessionStorage.getItem("admin-smoke")).users[0].roles[0].role_code === "INSPECTOR"'));
  console.log('PASS customer profile and permission/status form');

  await navigate('/admin/models');await waitFor('document.body.innerText.includes("iPhone 13")');await click('Thêm model');await fill('input[name=model_name]','iPhone model kiểm thử');await fill('select[name=brand_id]','1');await fill('select[name=category_id]','1');await click('Tạo model thiết bị');await waitFor('document.body.innerText.includes("iPhone model kiểm thử")');
  console.log('PASS product model creation');

  await navigate('/admin/payouts');await waitFor('!!document.querySelector(".admin-table tbody tr")');await click('Chi tiết & chi trả');await waitFor('!!document.querySelector("input[name=confirmed]")');await evaluate('document.querySelector("input[name=confirmed]").click()');await click('Khóa người nhận & tạo VietQR');await waitFor('!!document.querySelector("input[name=payment_reference]")');await fill('input[name=payment_reference]','BANK-TEST-001');await fill('input[name=serial_number]','SERIAL-ACTUAL-001');await evaluate('document.querySelector("input[name=recipient_confirmed]").click();document.querySelector("input[name=transfer_confirmed]").click()');await click('Ghi nhận chi trả & nhập kho');await waitFor('document.body.innerText.includes("Đã ghi nhận khoản chi được đối soát")');
  assert.equal(await evaluate('JSON.parse(sessionStorage.getItem("admin-smoke")).payouts[0].payment_reference'),'BANK-TEST-001');
  console.log('PASS payout reconciliation with transaction reference');

  await navigate('/admin/settings');await waitFor('!!document.querySelector("input[name=store_name]")');await fill('input[name=support_email]','help@example.test');await fill('textarea[name=drop_off_address]','Điểm nhận thiết bị đã xác minh');await click('Lưu cài đặt');await waitFor('document.body.innerText.includes("Đã lưu thông tin cửa hàng")');
  await navigate('/support');await waitFor('document.querySelector(".store-contact")?.textContent.includes("help@example.test")');
  assert.equal(await evaluate('document.querySelectorAll(".store-cart,article button").length'),0);
  console.log('PASS persistent store settings and public contact');

  await navigate('/admin/reports');await waitFor('!!document.querySelector(".admin-chart-bars")');await fill('select[aria-label="Khoảng thời gian báo cáo"]','7');await waitFor('document.querySelectorAll(".admin-chart-bars button").length === 7');await click('Xuất báo cáo');await waitFor('!!window.adminCsv');assert(await evaluate('window.adminCsv.includes("9000000")'));
  console.log('PASS report period and CSV export');

  await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});await navigate('/admin');await waitFor('document.querySelectorAll(".admin-metric").length === 4');await pause(150);
  assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Mobile admin overflows');
  screenshot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});writeFileSync('storage/logs/reloop-admin-fixture-mobile.png',Buffer.from(screenshot.data,'base64'));
  await evaluate('document.querySelector(".admin-open-menu").click()');await waitFor('document.querySelector(".admin-sidebar").classList.contains("is-open")');await evaluate('[...document.querySelectorAll(".admin-sidebar a")].find(a=>a.getAttribute("href")==="/admin/orders").click()');await waitFor('location.pathname === "/admin/orders" && !document.querySelector(".admin-sidebar").classList.contains("is-open")');
  for(const path of ['/admin/orders','/admin/products','/admin/inventory','/admin/customers','/admin/models','/admin/payouts','/admin/settings','/admin/returns']){
    await navigate(path);await waitFor('!!document.querySelector(".admin-content main h1") && !document.querySelector(".admin-loading")');assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'Mobile overflow at '+path);
  }
  await send('Emulation.setDeviceMetricsOverride',{width:320,height:740,deviceScaleFactor:1,mobile:true});await navigate('/admin');await waitFor('document.querySelectorAll(".admin-metric").length === 4');assert(await evaluate('document.documentElement.scrollWidth<=innerWidth'),'320px admin overflow');
  await navigate('/cart');await waitFor('location.pathname === "/admin"');
  await evaluate('localStorage.setItem("reloop_user",JSON.stringify({roles:["BUYER"]}))');await navigate('/admin');await waitFor('document.body.innerText.includes("chưa được cấp quyền")');assert.equal(await evaluate('document.querySelectorAll(".admin-sidebar").length'),0);
  console.log('PASS mobile 320/390px, navigation, staff purchase restriction and buyer admin guard');
  assert.equal(exceptions.length,0,JSON.stringify(exceptions));
  console.log('PASS no uncaught admin browser exceptions');
} finally {
  if (socket?.readyState === WebSocket.OPEN) {
    try { await send('Browser.close'); } catch {}
    socket.close();
  }
  browser.kill();
}
