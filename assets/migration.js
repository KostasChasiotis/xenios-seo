(() => {
    'use strict';
    const root = document.getElementById('xseo-migration');
    if (!root) return;
    const source = root.querySelector('select');
    const scan = root.querySelector('[data-action="scan"]');
    const apply = root.querySelector('[data-action="apply"]');
    const stop = root.querySelector('[data-action="stop"]');
    const download = root.querySelector('[data-action="download"]');
    const status = root.querySelector('[data-role="status"]');
    const counts = root.querySelector('[data-role="counts"]');
    const report = root.querySelector('[data-role="report"]');
    let running = false, stopped = false, approvedSource = null, reportData = null;
    download.addEventListener('click', () => {
        if (!reportData) return;
        const {selected,mode,totals,details,detailTotal} = reportData;
        const text = `${selected} — ${mode}\n${Object.entries(totals).map(([key,value])=>`${key}: ${value}`).join('\n')}\n\n${details.join('\n')}` + (detailTotal > details.length ? `\nReport detail limit reached: ${detailTotal - details.length} additional entries are included in totals only.` : '');
        const url = URL.createObjectURL(new Blob([text], {type:'text/plain;charset=utf-8'}));
        const link = document.createElement('a'); link.href = url; link.download = 'xenios-seo-migration-report.txt'; link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    source.addEventListener('change', () => { approvedSource = null; reportData = null; download.disabled = true; apply.disabled = true; counts.textContent = ''; report.value = ''; status.textContent = 'Run a new dry run.'; });
    stop.addEventListener('click', () => { stopped = true; stop.disabled = true; status.textContent = 'Stopping after the current batch…'; });
    async function run(mode) {
        if (running || (mode === 'apply' && approvedSource !== source.value)) return;
        if (mode === 'apply' && !window.confirm('Import missing Xenios SEO fields? Existing and source fields will not be overwritten. Previously completed batches cannot be undone here.')) return;
        const selected = source.value;
        approvedSource = null; running = true; stopped = false;
        source.disabled = scan.disabled = apply.disabled = true; stop.disabled = false;
        counts.textContent = ''; report.value = ''; reportData = null; download.disabled = true;
        const totals = {}, details = []; let detailTotal = 0;
        try {
            for (const kind of ['post', 'term']) {
                let cursor = 0, done = false;
                while (!done && !stopped) {
                    status.textContent = `${mode === 'scan' ? 'Dry run' : 'Import'} — ${kind} #${cursor}…`;
                    const body = new URLSearchParams({action:'xseo_migrate', nonce:root.dataset.nonce, source:selected, mode, kind, cursor:String(cursor)});
                    const response = await fetch(root.dataset.endpoint, {method:'POST', credentials:'same-origin', body, cache:'no-store'});
                    const json = await response.json();
                    if (!response.ok || !json.success) throw new Error(json.data?.message || 'Request failed.');
                    const data = json.data;
                    if (!data.done && (!Number.isSafeInteger(data.cursor) || data.cursor <= cursor)) throw new Error('Migration cursor did not advance.');
                    for (const [key, number] of Object.entries(data.counts)) totals[key] = (totals[key] || 0) + number;
                    detailTotal += data.details.length;
                    details.push(...data.details.slice(0, Math.max(0, 50000 - details.length)));
                    const labels = {scanned:'Content items checked', skipped:'Content items with nothing to import', ready:'Fields ready to import', imported:'Fields imported', unchanged:'Fields already satisfied', conflict:'Fields in conflict (preserved)', review:'Fields needing attention', denied:'Content items not editable', failed:'Field writes failed'};
                    counts.textContent = Object.entries(totals).map(([key, value]) => `${labels[key] || key}: ${value}`).join('\n');
                    report.value = details.slice(0,500).join('\n') + (detailTotal > 500 ? `\n… ${detailTotal - 500} additional entries; download the report for details.` : '');
                    reportData = {selected,mode,totals,details,detailTotal};
                    download.disabled = false;
                    done = data.done; cursor = data.cursor;
                }
                if (stopped) break;
            }
            if (stopped) status.textContent = 'Stopped. Run another dry run to continue. Completed imports remain saved.';
            else {
                status.textContent = mode === 'scan' ? 'Dry run complete. Review the results before importing.' : 'Import complete. Review conflicts, invalid values and failures before switching SEO plugins.';
                if (mode === 'scan') approvedSource = selected;
            }
        } catch (error) {
            status.textContent = `Migration interrupted: ${error.message} Run another dry run to continue.`;
        } finally {
            running = false; source.disabled = scan.disabled = false; stop.disabled = true; apply.disabled = approvedSource !== source.value;
        }
    }
    scan.addEventListener('click', () => run('scan'));
    apply.addEventListener('click', () => run('apply'));
})();
