'use strict';
// File.size is a browser-side preflight, never proof of source bytes on the server.
((root)=>{
 const validate=(file,limit)=>{
  if(!Number.isSafeInteger(limit)||limit<1)throw Error('SOURCE_LIMIT_CONFIGURATION');
  if(!file||!Number.isSafeInteger(file.size)||file.size<1||file.size>limit)throw Error('FILE_SIZE');
  return file;
 };
 const rowCount=(count,limit)=>{
  if(!Number.isSafeInteger(limit)||limit<1||!Number.isSafeInteger(count)||count<0)throw Error('ROW_LIMIT_CONFIGURATION');
  if(count>limit)throw Error('ROW_LIMIT');return count;
 };
 const countChunks=async(chunks,limit,stop=()=>false)=>{let count=0;rowCount(0,limit);if(stop())throw Error('paused');for await(const chunk of chunks){if(stop())throw Error('paused');if(!Number.isSafeInteger(chunk.rows)||chunk.rows<1)throw Error('INVALID_ROWS');count+=chunk.rows;rowCount(count,limit);}if(stop())throw Error('paused');return count;};
 const api=Object.freeze({validate,rowCount,countChunks});root.SourceFilePreflight=api;
 if(typeof module==='object'&&module.exports)module.exports=api;
})(globalThis);
