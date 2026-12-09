import {createServer} from 'node:http';
import worker from '../worker/server.js';
import {database} from './sqlite-adapter.mjs';
const DB=database();
createServer(async(req,res)=>{try{const chunks=[];for await(const chunk of req)chunks.push(chunk);const request=new Request('http://localhost:4175'+req.url,{method:req.method,headers:req.headers,...(['GET','HEAD'].includes(req.method)?{}:{body:Buffer.concat(chunks)})});const result=await worker.fetch(request,{DB});res.writeHead(result.status,Object.fromEntries(result.headers));res.end(Buffer.from(await result.arrayBuffer()));}catch{res.writeHead(500);res.end('Preview request failed.');}}).listen(4175,'127.0.0.1',()=>console.log('Local: http://localhost:4175'));
