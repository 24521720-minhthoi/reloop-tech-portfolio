import {createHmac,randomBytes,timingSafeEqual} from "node:crypto";
const name="reloop_demo_visitor", lifetime=30*24*60*60;
function key(){const secret=process.env.RELOOP_SESSION_SECRET;if(!secret||secret.length<32)throw new Error("RELOOP_SESSION_SECRET must be configured");return secret;}
function sign(value:string){return createHmac("sha256",key()).update(value).digest("hex");}
function verify(cookie:string){
  const [id,expires,signature]=cookie.split(".");
  if(!/^[a-f0-9]{64}$/.test(id||"")||!/^\d{10}$/.test(expires||"")||!/^[a-f0-9]{64}$/.test(signature||"")||Number(expires)<=Date.now()/1000)return null;
  const expected=Buffer.from(sign(`${id}.${expires}`),"hex"),actual=Buffer.from(signature,"hex");
  return actual.length===expected.length&&timingSafeEqual(expected,actual)?{id,expires:Number(expires)}:null;
}
export function guestSession(request:Request){
  key();
  const existing=(request.headers.get("cookie")||"").split(";").map(x=>x.trim()).find(x=>x.startsWith(name+"="))?.slice(name.length+1)||"";
  const session=verify(existing),id=session?.id||randomBytes(32).toString("hex");
  const expires=Math.floor(Date.now()/1000)+lifetime;
  const content=`${id}.${expires}`;
  const secure=new URL(request.url).protocol==="https:"||Boolean(process.env.VERCEL);
  return {owner:`guest:${id}`,cookie:!session||session.expires-Date.now()/1000<7*86400?`${name}=${content}.${sign(content)}; Path=/; Max-Age=${lifetime}; HttpOnly; SameSite=Lax${secure?"; Secure":""}`:undefined};
}
export function trustedOrigin(request:Request){
  if(["GET","HEAD","OPTIONS"].includes(request.method))return true;
  if(request.headers.get("sec-fetch-site")==="cross-site")return false;
  const origin=request.headers.get("origin");
  if(!origin)return true;
  try{return new URL(origin).host===new URL(request.url).host;}catch{return false;}
}
