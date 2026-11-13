'use strict';
// File.size is a browser-side preflight, never proof of source bytes on the server.
((root)=>{
 const validate=(file,limit)=>{
  if(!Number.isSafeInteger(limit)||limit<1)throw Error('SOURCE_LIMIT_CONFIGURATION');
  if(!file||!Number.isSafeInteger(file.size)||file.size<1||file.size>limit)throw Error('FILE_SIZE');
  return file;
 };
 const api=Object.freeze({validate});root.SourceFilePreflight=api;
 if(typeof module==='object'&&module.exports)module.exports=api;
})(globalThis);
