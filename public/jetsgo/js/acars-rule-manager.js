(() => {
  'use strict';
  const root = document.getElementById('acars-rules');
  if (!root) return;
  const data = JSON.parse(document.getElementById('acars-rule-data').textContent);
  const form = root.querySelector('#acars-rule-form');
  const field = name => form.elements.namedItem(name);
  const metrics = data.metrics;
  const group = root.querySelector('#acars-match');
  const clauses = root.querySelector('#acars-clauses');
  const json = field('condition_json');
  const error = root.querySelector('#acars-json-error');
  const note = root.querySelector('#acars-editor-note');
  const title = root.querySelector('#acars-editor-title');
  const operators = {lt:'Less than',lte:'At most',gt:'Greater than',gte:'At least',eq:'Equals',neq:'Not equal'};
  let serial = 0;
  function option(select, value, label) { const opt = document.createElement('option'); opt.value=value;opt.textContent=label;select.append(opt); }
  function control(row, label, element) {
    const wrap=document.createElement('label');element.id='acars-clause-'+(++serial);wrap.htmlFor=element.id;wrap.append(document.createTextNode(label),element);row.append(wrap);element.className='form-control';return element;
  }
  function sync() {
    const values=[...clauses.children].map(row => {
      const metric=row.querySelector('[data-metric]').value;
      const input=row.querySelector('[data-value]');
      return {metric,op:row.querySelector('[data-op]').value,value:metrics[metric].type==='boolean'?input.value==='true':Number(input.value)};
    });
    json.value=JSON.stringify({[group.value]:values},null,2);error.textContent='';
  }
  function add(clause={metric:'ias_kt',op:'gt',value:260}) {
    if (clauses.children.length>=16) return;
    const row=document.createElement('div');row.className='acars-clause';
    const metric=control(row,'Signal',document.createElement('select'));metric.dataset.metric='';
    Object.entries(metrics).forEach(([key,m])=>option(metric,key,m.label+(m.supported?'':' · Needs verified client')));
    metric.value=clause.metric;
    const op=control(row,'Comparison',document.createElement('select'));op.dataset.op='';
    const valueWrap=document.createElement('label');valueWrap.textContent='Value';row.append(valueWrap);
    function setValue(value,selectedOp) {
      valueWrap.querySelector('input,select')?.remove();op.replaceChildren();
      const bool=metrics[metric.value].type==='boolean';
      Object.entries(operators).filter(([key])=>!bool||['eq','neq'].includes(key)).forEach(([key,label])=>option(op,key,label));
      op.value=bool&&!['eq','neq'].includes(selectedOp)?'eq':selectedOp;
      const input=document.createElement(bool?'select':'input');input.dataset.value='';input.id='acars-clause-'+(++serial);valueWrap.htmlFor=input.id;input.className='form-control';input.required=true;
      if(bool){option(input,'true','True / on');option(input,'false','False / off');input.value=String(value===true);}
      else {input.type='number';input.step='any';input.min='-1000000000';input.max='1000000000';input.value=Number.isFinite(value)?String(value):'0';}
      valueWrap.append(input);input.addEventListener('change',sync);input.addEventListener('input',sync);
    }
    setValue(clause.value,clause.op);
    const remove=document.createElement('button');remove.type='button';remove.className='btn btn-default';remove.textContent='Remove';remove.setAttribute('aria-label','Remove condition');remove.addEventListener('click',()=>{row.remove();sync();});row.append(remove);
    metric.addEventListener('change',()=>{setValue(0,'eq');sync();});op.addEventListener('change',sync);clauses.append(row);
  }
  function render(condition) {
    const keys=Object.keys(condition||{});const mode=keys[0];
    if(keys.length!==1||!['all','any'].includes(mode)||!Array.isArray(condition[mode])||condition[mode].length<1||condition[mode].length>16)throw Error('Use one all/any group with 1–16 conditions.');
    for(const c of condition[mode]) {
      if(!metrics[c.metric]||!operators[c.op]||Object.keys(c).length!==3)throw Error('Unknown signal or comparison.');
      if(metrics[c.metric].type==='boolean'?typeof c.value!=='boolean'||!['eq','neq'].includes(c.op):typeof c.value!=='number'||!Number.isFinite(c.value))throw Error('Use a number for numeric signals or true/false for switches.');
    }
    group.value=mode;clauses.replaceChildren();condition[mode].forEach(add);
  }
  function load(rule={}, isTemplate=false, focus=true) {
    form.reset();field('rule_id').value=isTemplate?'':rule.id||'';field('revision').value=isTemplate?'':rule.revision||'';
    field('rule_key').value=isTemplate?rule.id||'':rule.rule_key||'';field('rule_key').readOnly=!!rule.id&&!isTemplate;
    ['name','severity','points','min_duration_sec','cooldown_sec','sort_order'].forEach(key=>{if(rule[key]!==undefined)field(key).value=rule[key];});
    root.querySelector('#acars-enabled').checked=!isTemplate&&!!Number(rule.enabled);
    form.querySelectorAll('[name="phases[]"]').forEach(el=>{el.checked=(rule.phases||['climb']).includes(el.value);});
    const condition=rule.condition||{all:[{metric:'ias_kt',op:'gt',value:260}]};
    try {render(condition);sync();}catch(e){clauses.replaceChildren();json.value=JSON.stringify(condition,null,2);error.textContent=e.message;}
    if(window.jQuery?.fn?.iCheck)window.jQuery(form).find('input[type=checkbox]').iCheck('update');
    title.textContent=rule.id&&!isTemplate?'Edit rule':'New rule';note.textContent=rule.note||'';
    if(focus){title.scrollIntoView({block:'start'});title.focus({preventScroll:true});}
  }
  root.querySelectorAll('[data-edit-rule]').forEach(button=>button.addEventListener('click',()=>load(data.rules[button.dataset.editRule])));
  root.querySelectorAll('[data-new-rule]').forEach(button=>button.addEventListener('click',()=>load()));
  root.querySelector('[data-add-clause]').addEventListener('click',()=>{add();sync();});group.addEventListener('change',sync);
  root.querySelector('[data-apply-json]').addEventListener('click',()=>{try{render(JSON.parse(json.value));sync();}catch(e){error.textContent=e.message;}});
  const template=root.querySelector('#acars-template');
  template.addEventListener('change',()=>{root.querySelector('#acars-template-note').textContent=data.templates[template.value]?.note||'';});
  root.querySelector('[data-load-template]').addEventListener('click',()=>{if(data.templates[template.value])load(data.templates[template.value],true);});
  root.querySelectorAll('[data-confirm]').forEach(el=>el.addEventListener('submit',event=>{if(!window.confirm(el.dataset.confirm))event.preventDefault();}));
  function filter(){const query=root.querySelector('#acars-rule-search').value.toLowerCase();const status=root.querySelector('#acars-rule-status').value;let shown=0;root.querySelectorAll('[data-rule-row]').forEach(row=>{row.hidden=!(row.textContent.toLowerCase().includes(query)&&(!status||row.dataset.status===status));if(!row.hidden)shown++;});root.querySelector('#acars-search-empty').hidden=shown>0;}
  root.querySelector('#acars-rule-search').addEventListener('input',filter);root.querySelector('#acars-rule-status').addEventListener('change',filter);
  form.addEventListener('submit',event=>{
    try{const parsed=JSON.parse(json.value);render(parsed);if(!form.querySelector('[name="phases[]"]:checked'))throw Error('Select at least one flight phase.');
      if(root.querySelector('#acars-enabled').checked&&Object.values(parsed)[0].some(c=>!metrics[c.metric].supported))throw Error('Save this rule disabled until its client release is verified.');
      if(field('severity').value==='info'&&Number(field('points').value)!==0)throw Error('Informational rules need zero points.');
    }catch(e){event.preventDefault();error.textContent=e.message;note.textContent=e.message;title.focus();}
  });
  filter();
  load({},false,false);
  if(data.old){const old=data.old;try{old.condition=JSON.parse(old.condition_json);}catch{}old.id=old.rule_id;load(old,false,false);json.value=old.condition_json||json.value;}
})();
