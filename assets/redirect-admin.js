(() => {
    'use strict';
    const statusClass=(node,state,text)=>{node.className='xseo-import-status is-'+state;node.textContent=text;};
    const request=async(root,params)=>{
        const body=new URLSearchParams({nonce:root.dataset.nonce,...params});
        const response=await fetch(root.dataset.endpoint,{method:'POST',credentials:'same-origin',cache:'no-store',body});
        const json=await response.json();
        if(!response.ok||!json.success)throw new Error(json.data?.message||'Request failed.');
        return json.data;
    };
    const init=()=>{
        const editor=document.querySelector('.xseo-redirect-editor');
        if(editor){
            const code=editor.querySelector('[name="code"]'),dest=editor.querySelector('[name="destination"]');
            const refresh=()=>{const gone=Number(code.value)>=400;editor.querySelector('[data-role="destination"]').hidden=gone;editor.querySelector('[data-role="query"]').hidden=gone;dest.required=!gone;};
            code.addEventListener('change',refresh);refresh();
        }
        document.querySelectorAll('.xseo-delete').forEach(button=>button.addEventListener('click',event=>{if(!window.confirm('Delete this redirect?'))event.preventDefault();}));
        const root=document.getElementById('xseo-redirect-migration');
        if(root)mountImport(root);
        const chain=document.getElementById('xseo-chain-review');
        if(chain)mountChains(chain);
    };
    const mountImport=root=>{
        const actions=Object.fromEntries(['scan','apply','stop','download'].map(key=>[key,root.querySelector('[data-action="'+key+'"]')]));
        const status=root.querySelector('[data-role="status"]'),counts=root.querySelector('[data-role="counts"]'),report=root.querySelector('[data-role="report"]');
        const review=root.querySelector('[data-role="domains"]'),list=root.querySelector('[data-role="domain-list"]');
        const approved=new Set();let domains=new Map(),busy=false,stop=false,scanned=false,scannedChoices='',overflow=false,countsText='';
        const choices=()=>JSON.stringify([...approved].sort());
        const renderDomains=()=>{
            review.hidden=domains.size===0&&!overflow;list.textContent='';
            for(const [key,d] of [...domains].sort((a,b)=>a[0].localeCompare(b[0]))){
                const card=document.createElement('div');card.className='xseo-domain-row';
                const head=document.createElement('div');head.className='xseo-domain-title';
                const name=document.createElement('strong');name.textContent=key;
                const total=document.createElement('span');total.textContent=d.count+' sources';head.append(name,total);card.append(head);
                const example=document.createElement('p');example.className='description';example.textContent='Example: '+d.example+' → '+d.relative;card.append(example);
                const label=document.createElement('label');label.textContent='Destination handling ';
                const select=document.createElement('select');select.setAttribute('aria-label','Destination handling for '+key);
                for(const [value,text] of [['external','Keep absolute'],['relative','Convert to relative']]){const opt=document.createElement('option');opt.value=value;opt.textContent=text;select.append(opt);}
                select.value=approved.has(key)?'relative':'external';select.disabled=busy;
                select.addEventListener('change',()=>{
                    if(select.value==='relative')approved.add(key);else approved.delete(key);
                    scanned=false;actions.apply.disabled=true;statusClass(status,'warning','Domain choices changed. Run a new dry run.');
                });
                label.append(select);card.append(label);list.append(card);
            }
            if(overflow){const note=document.createElement('p');note.textContent='Domain review is limited to 250 origins. Additional domains remain absolute.';list.append(note);}
        };
        async function run(mode){
            const selected=choices();
            if(busy||(mode==='apply'&&(!scanned||selected!==scannedChoices)))return;
            if(mode==='apply'&&!window.confirm('Import missing redirect rules using the reviewed domain choices? Existing rules will not be overwritten.'))return;
            busy=true;stop=false;scanned=false;actions.scan.disabled=actions.apply.disabled=actions.download.disabled=true;actions.stop.disabled=false;
            list.querySelectorAll('select').forEach(el=>{el.disabled=true;});
            let cursor=0,offset=0,totals={},issues=[],done=false;domains=new Map();overflow=false;countsText='';counts.textContent='';report.value='';
            try{
                while(!stop&&!done){
                    statusClass(status,'running',mode==='scan'?'Checking Rank Math redirects…':'Importing Rank Math redirects…');
                    const data=await request(root,{action:'xseo_redirect_migrate',mode,cursor:String(cursor),offset:String(offset),approved_origins:selected});
                    for(const [key,value] of Object.entries(data.counts))totals[key]=(totals[key]||0)+Number(value);
                    for(const [key,domain] of Object.entries(data.domains||{})){
                        if(domains.has(key))domains.get(key).count+=Number(domain.count);
                        else if(domains.size<250)domains.set(key,{...domain,count:Number(domain.count)});
                        else overflow=true;
                    }
                    issues.push(...data.issues.slice(0,Math.max(0,1000-issues.length)));
                    const labels={portable_destinations:'Same-site absolute destinations normalized',external_query_disabled:'External destinations (query forwarding disabled for safety)'};
                    countsText=Object.entries(totals).map(([key,value])=>(labels[key]||key)+': '+value).join('\n');
                    if(window.XseoAdminUI)window.XseoAdminUI.counts(counts,totals,labels);else counts.textContent=countsText;
                    report.value=issues.join('\n');
                    const next=Number(data.cursor),nextOffset=Number(data.offset||0);done=data.done===true;
                    if(!done&&(next<cursor||(next===cursor&&nextOffset<=offset)))throw new Error('Migration did not advance; stopped safely.');
                    cursor=next;offset=nextOffset;
                }
                scanned=mode==='scan'&&done&&!stop;scannedChoices=selected;
                const warning=Boolean(totals.conflicts||totals.invalid||issues.length||overflow);
                if(!done||stop)statusClass(status,'warning','Stopped after the current batch. Rerun safely to continue.');
                else if(mode==='scan')statusClass(status,warning?'warning':'info','Dry run complete. Review destination domains and any issues before importing.');
                else statusClass(status,warning?'warning':'success',warning?'Import complete — review reported issues.':'Import complete. Redirect rules saved.');
            }catch(error){statusClass(status,'error',String(error.message||error)+' Rerun the dry run to continue.');}
            finally{busy=false;actions.scan.disabled=false;actions.apply.disabled=!scanned;actions.stop.disabled=true;actions.download.disabled=false;renderDomains();}
        }
        actions.scan.addEventListener('click',()=>run('scan'));
        actions.apply.addEventListener('click',()=>run('apply'));
        actions.stop.addEventListener('click',()=>{stop=true;actions.stop.disabled=true;});
        actions.download.addEventListener('click',()=>{
            const domainReport=[...domains].map(([key,d])=>key+': '+d.count+' sources; '+(approved.has(key)?'convert to relative':'keep absolute')).join('\n');
            const url=URL.createObjectURL(new Blob([countsText+'\n\n'+domainReport+'\n\n'+report.value],{type:'text/plain;charset=utf-8'}));const a=document.createElement('a');a.href=url;a.download='xenios-redirect-import-report.txt';a.click();URL.revokeObjectURL(url);
        });
    };
    const mountChains=root=>{
        const scan=root.querySelector('[data-action="scan"]'),stopBtn=root.querySelector('[data-action="stop"]'),bulk=root.querySelector('[data-action="optimize"]');
        const status=root.querySelector('[data-role="status"]'),counts=root.querySelector('[data-role="counts"]'),list=root.querySelector('[data-role="findings"]');
        let findings=[],busy=false,stop=false,done=false;
        function render(){
            list.textContent='';
            for(const item of findings){
                const card=document.createElement('section');card.className='xseo-chain-card';
                const head=document.createElement('div');head.className='xseo-domain-title';
                const label=document.createElement('strong');label.textContent='Rule #'+item.id;
                const badge=document.createElement('span');badge.className='xseo-status-pill '+(item.error?'is-error':item.safe?'is-success':'is-warning');badge.textContent=item.error?'Error':item.safe?'Safe to shorten':'Manual review';head.append(label,badge);card.append(head);
                const path=document.createElement('div');path.className='xseo-chain-path';
                item.steps.forEach((value,i)=>{if(i){const arrow=document.createElement('span');arrow.textContent='→';arrow.setAttribute('aria-hidden','true');path.append(arrow);}const node=document.createElement('code');node.textContent=value;path.append(node);});card.append(path);
                const message=document.createElement('p');message.textContent=item.message;card.append(message);
                if(item.safe){const target=document.createElement('p');target.textContent='Suggested destination: '+item.target;card.append(target);const button=document.createElement('button');button.type='button';button.className='button';button.textContent='Optimize this rule';button.disabled=busy;button.addEventListener('click',()=>apply([item]));card.append(button);}
                list.append(card);
            }
            bulk.disabled=busy||!findings.some(item=>item.safe);
        }
        async function run(){
            if(busy)return;busy=true;stop=false;done=false;findings=[];list.textContent='';scan.disabled=bulk.disabled=true;stopBtn.disabled=false;
            let cursor=0,scanned=0,patterns=0,aliases=0;
            try{
                while(!stop&&!done){
                    statusClass(status,'running','Checking stored redirect rules…');
                    const data=await request(root,{action:'xseo_redirect_chains',task:'scan',cursor:String(cursor)});
                    findings.push(...data.items);scanned+=Number(data.scanned);patterns+=Number(data.patterns);aliases+=Number(data.aliases);
                    counts.textContent='Rules checked: '+scanned+'\nFindings: '+findings.length+'\nPattern rules requiring URL samples: '+patterns+'\nAutomatic aliases skipped: '+aliases;
                    done=data.done===true;const next=Number(data.cursor);
                    if(!done&&next<=cursor)throw new Error('Scan did not advance.');cursor=next;
                    // Bound DOM memory; results are explicitly marked incomplete.
                    if(findings.length>=1000&&!done){stop=true;break;}
                }
                statusClass(status,done?(findings.length?'warning':'success'):'warning',done?(findings.length?'Check complete. Review the findings.':'Check complete. No chains found among the checked exact rules.'):'Check stopped or result limit reached. Optimize reviewed rules, then check again.');
            }catch(error){statusClass(status,'error',String(error.message||error));}
            finally{busy=false;scan.disabled=false;stopBtn.disabled=true;render();}
        }
        async function apply(items){
            if(busy||!items.length||!window.confirm('Shorten '+items.length+' reviewed redirect rule(s)? Changed or unsafe chains will be skipped.'))return;
            busy=true;scan.disabled=bulk.disabled=true;render();let saved=0,skipped=0;
            // Longest chains first: shortening an upstream rule does not invalidate downstream reviews.
            const ordered=[...items].sort((a,b)=>b.hops-a.hops||a.id-b.id);
            try{
                for(let i=0;i<ordered.length;i+=50){
                    statusClass(status,'running','Optimizing reviewed redirect rules…');
                    const data=await request(root,{action:'xseo_redirect_chains',task:'apply',plans:JSON.stringify(ordered.slice(i,i+50).map(({id,revision})=>({id,revision})))});
                    for(const result of data.results){if(result.saved){saved++;findings=findings.filter(item=>item.id!==result.id);}else{skipped++;const item=findings.find(item=>item.id===result.id);if(item){item.safe=false;item.message=result.message;}}}
                }
                statusClass(status,skipped?'warning':'success','Optimization complete: '+saved+' saved, '+skipped+' skipped. Check again to refresh the results.');
            }catch(error){statusClass(status,'error',String(error.message||error)+' Check again before retrying.');findings=[];}
            finally{busy=false;scan.disabled=false;render();}
        }
        scan.addEventListener('click',run);stopBtn.addEventListener('click',()=>{stop=true;stopBtn.disabled=true;});bulk.addEventListener('click',()=>apply(findings.filter(item=>item.safe)));
    };
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
