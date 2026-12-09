import {readFile,writeFile,mkdir,rm,cp} from 'node:fs/promises';
import {resolve} from 'node:path';
const root=resolve(import.meta.dirname,'..');

const files={
 '/app.js':['worker/app.js','text/javascript; charset=utf-8'],
 '/app.css':['worker/app.css','text/css; charset=utf-8'],
 '/logo.png':['assets/logo.png','image/png'],
 '/welcome-assets.png':['assets/welcome-assets.png','image/png'],
 '/favicon.svg':['assets/favicon.svg','image/svg+xml'],
 '/inter.woff2':['assets/inter.woff2','font/woff2'],
 '/license.txt':['assets/LICENSE.txt','text/plain; charset=utf-8']
};
const assets={};for(const [url,[path,type]] of Object.entries(files)){assets[url]={type,body:(await readFile(resolve(root,path))).toString('base64')};}
const page=await readFile(resolve(root,'worker/page.html'),'utf8');
const generated=`export const page=${JSON.stringify(page)};\nexport const assets=${JSON.stringify(assets)};\n`;
await writeFile(resolve(root,'worker/generated.js'),generated);
const model=await readFile(resolve(root,'worker/model.js'),'utf8');
const server=(await readFile(resolve(root,'worker/server.js'),'utf8')).split('\n').filter(x=>!x.startsWith('import ')).join('\n');
await rm(resolve(root,'dist'),{recursive:true,force:true});await mkdir(resolve(root,'dist/server'),{recursive:true});await mkdir(resolve(root,'dist/.openai'),{recursive:true});
await writeFile(resolve(root,'dist/server/index.js'),generated+model+'\n'+server);
await cp(resolve(root,'.openai/hosting.json'),resolve(root,'dist/.openai/hosting.json'));
await cp(resolve(root,'drizzle'),resolve(root,'dist/drizzle'),{recursive:true});
console.log('Built Stats SA public demo with D1 storage and self-contained assets.');
