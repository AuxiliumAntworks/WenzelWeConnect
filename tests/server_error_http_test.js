'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs/promises');
const os=require('node:os');
const path=require('node:path');
const net=require('node:net');
const {spawn}=require('node:child_process');
(async()=>{
 const root=await fs.mkdtemp(path.join(os.tmpdir(),'weconnect-error-http-'));
 const probe=net.createServer();await new Promise(resolve=>probe.listen(0,'127.0.0.1',resolve));const port=probe.address().port;await new Promise(resolve=>probe.close(resolve));
 const server=spawn('php',['-S','127.0.0.1:'+port,path.join(__dirname,'support/server_error_worker.php')],{env:{...process.env,SYSTEM_ERROR_REPORT_DIR:root},stdio:['ignore','ignore','pipe']});
 let logs='';server.stderr.on('data',data=>{logs+=data;});
 try {
  for(let attempt=0;attempt<50&&!logs.includes('started');attempt++)await new Promise(resolve=>setTimeout(resolve,50));
  assert.ok(logs.includes('started'),'Isolated PHP server started');
  const get=(mode,headers={})=>fetch('http://127.0.0.1:'+port+'/?mode='+mode,{headers});
  assert.equal((await get('normal')).status,200);
  for(const mode of ['exception','fatal','handled']) {
   const response=await get(mode);assert.equal(response.status,500,mode+' status');
   const body=await response.text();assert.ok(!body.includes('hidden-value'),'Secret absent from response');
   if(mode!=='handled') {
    assert.match(response.headers.get('x-wenzel-error-reference'),/^ERR-/);assert.match(body,/Fehlerreferenz/);
    assert.ok(body.indexOf('Fehlerreferenz:') < body.indexOf('</section>'),'Reference stays inside error card');
    assert.equal((body.match(/Fehlerreferenz:/g)||[]).length,1);
    assert.ok(!body.includes('<img'),'Error branding needs no image request');
   }
  }
  const response=await get('exception',{Accept:'application/json'});assert.equal(response.status,500);
  assert.equal(response.headers.get('content-type'),'application/json; charset=utf-8');
  const json=await response.json();assert.equal(json.error,'internal_server_error');assert.match(json.reference,/^ERR-/);
  for (const [mode,status] of [['unavailable',503],['gateway',502]]) {
   const reply=await get(mode);assert.equal(reply.status,status);await reply.text();
  }
  const reports=(await fs.readdir(root)).filter(file=>file.endsWith('.json'));assert.equal(reports.length,5,'All error classes queued');
  const statuses=[];
  for(const file of reports){const text=await fs.readFile(path.join(root,file),'utf8');assert.ok(!text.includes('hidden-value'),'Secret absent from outbox');const report=JSON.parse(text).report;statuses.push(report.http_status);
   if(report.type.startsWith('HTTP ')){assert.equal(report.type,'HTTP '+report.http_status);assert.ok(report.message.includes('Antwortstatus '+report.http_status));}
  }
  assert.deepEqual(statuses.sort(),[500,500,500,502,503]);
  assert.match(logs,/HTTP 503 HTTP 503/);assert.match(logs,/HTTP 502 HTTP 502/);
  console.log('server error HTTP tests passed');
 } finally {
  const stopped=new Promise(resolve=>server.once('exit',resolve));server.kill();await stopped;await fs.rm(root,{recursive:true,force:true});
 }
})().catch(error=>{console.error(error);process.exit(1);});
