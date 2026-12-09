import {seed,applyCommand,summary,DemoError,roles} from './model.js';
import {page,assets} from './generated.js';
const cookieName='statssa_demo_workspace';
const headers={'cache-control':'no-store','x-content-type-options':'nosniff','referrer-policy':'same-origin','permissions-policy':'camera=(), microphone=(), geolocation=()','content-security-policy':"default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'"};
const json=(data,status=200,extra={})=>new Response(JSON.stringify(data),{status,headers:{...headers,'content-type':'application/json; charset=utf-8',...extra}});
async function workspace(request,env){
 const candidate=(request.headers.get('cookie')||'').split(';').map(x=>x.trim()).find(x=>x.startsWith(cookieName+'='))?.slice(cookieName.length+1);
 const now=new Date(),time=now.toISOString();
 if(candidate&&/^[a-f0-9]{64}$/.test(candidate)){const r=await env.DB.prepare('SELECT * FROM demo_workspaces WHERE id = ? AND expires_at > ?').bind(candidate,time).first();if(r)return {id:candidate,state:JSON.parse(r.state),version:r.version};}
 await env.DB.prepare('DELETE FROM demo_workspaces WHERE id IN (SELECT id FROM demo_workspaces WHERE expires_at <= ? LIMIT 50)').bind(time).run();
 const id=Array.from(crypto.getRandomValues(new Uint8Array(32)),x=>x.toString(16).padStart(2,'0')).join('');const state=seed(time),expires=new Date(now.getTime()+14*86400000).toISOString();
 await env.DB.prepare('INSERT INTO demo_workspaces (id,state,version,created_at,updated_at,expires_at) VALUES (?,?,1,?,?,?)').bind(id,JSON.stringify(state),time,time,expires).run();
 return {id,state,version:1,cookie:`${cookieName}=${id}; Path=/; HttpOnly; SameSite=Strict; Max-Age=1209600${new URL(request.url).protocol==='https:'?'; Secure':''}`};
}
export default {async fetch(request,env){
 const url=new URL(request.url),path=url.pathname;
 try{
 if(assets[path]){const a=assets[path],bytes=Uint8Array.from(atob(a.body),c=>c.charCodeAt(0));return new Response(bytes,{headers:{...headers,'content-type':a.type,'cache-control':'public, max-age=86400'}});}
 if(path==='/health')return json({status:'ok',mode:'public-demo',email:'disabled'});
 if(path.startsWith('/api/')){
  if(!env.DB)return json({message:'The demo database is not available yet. Please refresh shortly.'},503);
  if(!['/api/state','/api/command'].includes(path))return json({message:'Not found.'},404);
  if(path==='/api/state'&&request.method!=='GET'||path==='/api/command'&&request.method!=='POST')return json({message:'Method not allowed.'},405);
  if(request.method==='POST'){
   if(request.headers.get('origin')!==url.origin)return json({message:'Reload this page before continuing.'},403);
   if(!request.headers.get('content-type')?.startsWith('application/json'))return json({message:'Use a JSON request.'},415);
   if(Number(request.headers.get('content-length')||0)>65536)return json({message:'This request is too large.'},413);
  }
  const w=await workspace(request,env),extra=w.cookie?{'set-cookie':w.cookie}:{};
  if(path==='/api/state')return json({state:w.state,version:w.version,summary:summary(w.state),roles},200,extra);
  const raw=await request.text();if(raw.length>65536)return json({message:'This request is too large.'},413,extra);
  let command;try{command=JSON.parse(raw);}catch{return json({message:'Invalid request.'},400,extra);}
  const result=applyCommand(w.state,command);if(JSON.stringify(result.state).length>900000)return json({message:'This demo workspace is full. Reset it to continue.'},409,extra);
  if(!result.repeated){const update=await env.DB.prepare('UPDATE demo_workspaces SET state = ?, version = version + 1, updated_at = ? WHERE id = ? AND version = ?').bind(JSON.stringify(result.state),new Date().toISOString(),w.id,w.version).run();if(update.meta.changes!==1)return json({message:'This workspace changed in another tab. Refresh and review your action.'},409,extra);}
  return json({state:result.state,version:w.version+(result.repeated?0:1),summary:summary(result.state),message:result.message,roles},200,extra);
 }
 if(request.method!=='GET'&&request.method!=='HEAD')return json({message:'Method not allowed.'},405);
 return new Response(request.method==='HEAD'?null:page,{headers:{...headers,'content-type':'text/html; charset=utf-8'}});
 }catch(error){if(error instanceof DemoError)return json({message:error.message},error.status);console.error('Public demo request failed',error?.name);return json({message:'The demo could not finish that request. Please refresh and try again.'},500);}
}};
