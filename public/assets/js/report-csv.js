'use strict';
window.downloadReportCsv = (filename, rows, width) => {
    const cell = value => {
      const text = String(value);
      const safe = typeof value === 'string' && /^[\s\p{Cc}\p{Cf}]*[=+@＝＋＠－-]/u.test(text) ? "'"+text : text;
      return '"'+safe.replaceAll('"','""')+'"';
    };
    const csv = rows
      .map(row => Array.from({length:width},(_,i) => cell(row[i] ?? '')).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\ufeff', csv],{type:'text/csv;charset=utf-8'}));
    const link = document.createElement('a');
    link.href = url;
    link.download = filename+'.csv';
    link.hidden = true;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(()=>URL.revokeObjectURL(url), 1000);
};
