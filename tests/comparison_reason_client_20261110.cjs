'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('public/assets/js/service-workbench.js','utf8'),start=source.indexOf('function comparisonReasonText(code)'),end=source.indexOf('const localizeComparisonReasons',start);assert(start>=0&&end>start);
const expected={en:'Source resource, time zone or filter metadata is missing or invalid.',ru:'Ресурс, часовой пояс или метаданные фильтров источника отсутствуют либо некорректны.',uk:'Ресурс, часовий пояс або метадані фільтрів джерела відсутні чи некоректні.'};let n=0;
for(const lang of ['en','ru','uk','ua']){const context=vm.createContext({c:{lang}});vm.runInContext(source.slice(start,end),context);assert.equal(vm.runInContext("comparisonReasonText('INVALID_SOURCE_CONTEXT')",context),expected[lang==='ua'?'uk':lang]);n++;assert.equal(vm.runInContext("comparisonReasonText('UNKNOWN_REASON')",context),'UNKNOWN_REASON');n++;}
console.log(JSON.stringify({status:'PASS',assertions:n,scope:'Actual private client reason translator EN/RU/UK/UA and unknown-code preservation'}));
