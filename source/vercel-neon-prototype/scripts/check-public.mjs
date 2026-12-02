import assert from 'node:assert/strict';
import {mkdir,writeFile} from 'node:fs/promises';
const base='https://reloop-tech-nine.vercel.app';
let checks=0;
async function request(path,{cookie,token,method='GET',body,status=200}={}){
 const headers={Accept:'application/json'};
 if(cookie)headers.Cookie=cookie;if(token)headers.Authorization=`Bearer ${token}`;if(body!==undefined)headers['Content-Type']='application/json';
 const response=await fetch(base+path,{method,headers,redirect:'manual',signal:AbortSignal.timeout(45000),...(body!==undefined?{body:JSON.stringify(body)}:{})});
 assert.equal(response.status,status,`${path}: ${response.status}`);checks++;
 const json=await response.json();if(status<400){assert.equal(json.success,true,path);checks++;}
 return {data:json.data,cookie:response.headers.getSetCookie().map(x=>x.split(';')[0]).join('; ')};
}
const home=await fetch(base,{redirect:'manual',signal:AbortSignal.timeout(45000)});assert.equal(home.status,200);checks++;
assert((await home.text()).includes('Công nghệ tốt.'));checks++;
const identity=await request('/api/demo/identity');assert(identity.data.authenticated&&identity.cookie);checks++;
const cookie=identity.cookie;
const buyer=(await request('/api/demo/session',{cookie,method:'POST',body:{role:'BUYER'}})).data.access_token;
const admin=(await request('/api/demo/session',{cookie,method:'POST',body:{role:'ADMIN'}})).data.access_token;
const products=(await request('/api/catalog/listings',{cookie})).data;assert.equal(products.length,40);checks++;
const device=products.find(p=>p.status==='ACTIVE');assert(device);checks++;
await request('/api/buyer/cart/add',{cookie,token:buyer,method:'POST',body:{listing_id:device.listing_id}});
const key=crypto.randomUUID();
const checkout={listing_ids:[device.listing_id],shipping_address:{name:'Khách kiểm tra demo',phone:'0900000000',province:'TP. Hồ Chí Minh',ward:'Phường Demo',address:'123 Đường Demo — dữ liệu thử nghiệm'},contact_email:'demo-check@example.test',payment_method:'COD',shipping_method:'STANDARD',reward_code:'RELOOPDEMO',checkout_key:key,expected_total:device.price};
const order=(await request('/api/buyer/checkout',{cookie,token:buyer,method:'POST',body:checkout,status:201})).data;
assert.equal(order.total_amount,device.price);checks++;
const repeated=(await request('/api/buyer/checkout',{cookie,token:buyer,method:'POST',body:checkout,status:201})).data;assert.equal(repeated.order_id,order.order_id);checks++;
await request(`/api/demo/orders/${order.order_id}`,{cookie,token:admin,method:'PATCH',body:{status:'SHIPPED'}});
await request(`/api/demo/orders/${order.order_id}`,{cookie,token:admin,method:'PATCH',body:{status:'DELIVERED'}});
const received=(await request(`/api/buyer/orders/${order.order_id}`,{cookie,token:buyer})).data;assert.equal(received.status,'DELIVERED');checks++;
const visitor2=await request('/api/demo/identity');
await request(`/api/buyer/orders/${order.order_id}`,{cookie:visitor2.cookie,token:buyer,status:401});
const health=(await request('/api/health')).data;assert.equal(health.database,'connected');checks++;
const report={url:base,passed:true,checks,checked_at:new Date().toISOString(),catalog_products:products.length,flows:['public access without login','guest role selection','Neon PostgreSQL read/write','checkout idempotency','fulfillment','visitor isolation'],note:'Synthetic data in an isolated visitor session. No real payment, shipment or email.'};
await mkdir('outputs',{recursive:true});await writeFile('outputs/public-qa.json',JSON.stringify(report,null,2));console.log(JSON.stringify(report,null,2));
