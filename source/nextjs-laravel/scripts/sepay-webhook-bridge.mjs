// Expose only the SePay and GHN staging webhook endpoints, never storefront/admin/database.
import http from 'node:http';
const endpoint='/api/payments/sepay/webhook';
const ghnEndpoint='/api/webhooks/shipping/ghn-staging';
http.createServer(async(req,res)=>{
  const pathname=new URL(req.url,'http://127.0.0.1').pathname;
  const reply=(status,value)=>{res.writeHead(status,{'Content-Type':'application/json; charset=utf-8','Cache-Control':'no-store'});res.end(JSON.stringify(value));};
  if(![endpoint,ghnEndpoint].includes(pathname)||req.url.includes('?'))return reply(404,{success:false});
  if(!['GET','POST'].includes(req.method))return reply(405,{success:false});
  if(req.method==='POST'&&!/^application\/json(?:;|$)/i.test(req.headers['content-type']||''))return reply(415,{success:false});
  try{
    const chunks=[];let size=0;
    for await(const chunk of req){size+=chunk.length;if(size>65536)return reply(413,{success:false});chunks.push(chunk);}
    const response=await fetch('http://127.0.0.1:8000'+pathname,{method:req.method,headers:{Accept:'application/json','Content-Type':'application/json',Authorization:req.headers.authorization||'','X-GHN-Webhook-Secret':req.headers['x-ghn-webhook-secret']||''},...(req.method==='POST'?{body:Buffer.concat(chunks)}:{}),signal:AbortSignal.timeout(20000),redirect:'error'});
    // Local Laravel debug traces must never be forwarded through the public tunnel.
    if(!response.ok)return reply(response.status,{success:false,message:response.status===401?'Unauthorized':response.status===409?'Event conflict':response.status===422?'Invalid event':'Webhook request failed'});
    const data=await response.json();
    if(pathname===ghnEndpoint)return reply(response.status,req.method==='GET'?{service:'ReLoop GHN staging webhook',mode:'ghn_staging',method:'POST'}:{success:data.success===true});
    const mode=['test','live'].includes(data.mode)?data.mode:'unknown';
    if(req.method==='GET')return reply(200,{service:'ReLoop SePay webhook',mode,method:'POST',authentication:'API Key'});
    reply(response.status,{success:data.success===true,mode,status:data.status,duplicate:data.duplicate===true});
  }catch{reply(503,{success:false,message:'Webhook backend unavailable'});}
}).listen(8787,'127.0.0.1',()=>console.log('SePay endpoint bridge listening on 127.0.0.1:8787'));
