(() => {
    'use strict';
    // Shared presentation helper; no WP or plugin data is stored here.
    window.XseoAdminUI={counts(root,totals,labels={}){
        root.textContent='';
        const grid=document.createElement('div');grid.className='xseo-result-counts';
        for(const [key,value] of Object.entries(totals)){
            const item=document.createElement('div'),label=document.createElement('span'),number=document.createElement('strong');
            label.textContent=labels[key]||key.replace(/_/g,' ').replace(/^./,v=>v.toUpperCase());number.textContent=String(value);
            item.append(label,number);grid.append(item);
        }
        root.append(grid);
    }};
    function init(){
        document.querySelectorAll('.xseo-admin form.xseo-import-form').forEach(form=>{
            form.addEventListener('submit',event=>{
                if(form.dataset.xseoSubmitting==='1'){event.preventDefault();return;}
                form.dataset.xseoSubmitting='1';
                const status=form.querySelector('[data-role="upload-status"]');
                if(status){status.className='xseo-import-status is-running';status.textContent=event.submitter?.value==='scan'?'Checking the uploaded file…':'Importing the uploaded file…';}
                // Do not disable the submitter: its name/value selects CSV dry run vs apply.
            });
        });
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
