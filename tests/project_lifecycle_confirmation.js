'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
let submit,answer=false,asked=0,cancelled=0;
class Form{constructor(message){this.message=message;}hasAttribute(){return this.message!==null;}getAttribute(){return this.message;}}
vm.runInNewContext(fs.readFileSync('public/assets/js/project-lifecycle.js','utf8'),{HTMLFormElement:Form,document:{addEventListener(name,handler){assert.equal(name,'submit');submit=handler;}},window:{confirm(message){asked++;assert.equal(message,'Архивировать проект?');return answer;}}});
const event=target=>({target,preventDefault(){cancelled++;}});
submit(event(new Form('Архивировать проект?')));assert.equal(cancelled,1);answer=true;submit(event(new Form('Архивировать проект?')));assert.equal(cancelled,1);assert.equal(asked,2);submit(event(new Form(null)));submit(event({}));assert.equal(asked,2);
console.log('PASS cancel, confirm and unrelated forms');
