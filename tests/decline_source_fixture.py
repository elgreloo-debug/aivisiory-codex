"""Current PHP schema and real JS form code, isolated from customer sites."""
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[1]
FORM = '<form><select id="service-select"><option>decline_detection</option></select><input id="selected-url-id" value="0"><div id="service-html-field"><textarea id="service-html"></textarea></div><div id="service-profile-fields"></div></form>'
INIT = """([schema,lang,functions,collector])=>{
  window.c={lang};
  window.by=id=>document.getElementById(id);
  window.branchSelections={};
  window.profileSchema=()=>{
    const i=branchSelections.decline_detection||0;
    return {...schema.branches[i],branches:schema.branches,branchIndex:i};
  };
  window.syncCsvTemplate=()=>{};window.syncQueryField=()=>{};
  window.syncProfileFields=()=>{};
  window.clearFieldError=()=>{};
  window.invalidateFileRead=()=>{};
  window.eval(functions+collector);
  renderServiceProfile();
}"""
schema = json.loads(subprocess.check_output(['php', '-r', r'require "src/ServiceWorkbench/FormSchemas.php";echo json_encode(AIVisiory\ServiceWorkbench\FormSchemas::all()["decline_detection"],JSON_THROW_ON_ERROR);'], cwd=ROOT))
source = (ROOT/'public/assets/js/service-workbench.js').read_text()
# Load the real introduction helper and the complete multiline field renderer.
intro = source[source.index(' function pageCopy('):source.index(' function localizedResult(')]
functions = intro + source[source.index(' function sourceScopeBuilder('):source.index(' function attributedCountValue(')]
functions += source[source.index(' function historyDecimal('):source.index(' function preflightHistory(')]
# Include the whole multiline collector, with no unrelated renderers.
start = source.index(' function collectProfileData(')
collector = source[start:source.index('\n function ', start + 1)] + '\n'
