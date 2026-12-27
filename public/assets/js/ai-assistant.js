(() => {
  const root = document.getElementById('ambasa-ai');
  if (!root) return;
  const panel = document.getElementById('ambasa-ai-panel');
  const launch = root.querySelector('.ambasa-ai-launch');
  const thread = document.getElementById('ambasa-ai-thread');
  const input = document.getElementById('ambasa-ai-input');
  const form = document.getElementById('ambasa-ai-form');
  const prompts = document.getElementById('ambasa-ai-prompts');
  const progress = document.getElementById('ambasa-ai-progress');
  let busy = false;
  let loaded = false;

  const element = (tag, text, className) => {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
  };
  function inline(node, text) {
    // Build text nodes only. No model-generated HTML, scripts or links.
    for (const part of text.split(/(\*\*[^*]+\*\*|`[^`]+`)/g)) {
      if (part.startsWith('**') && part.endsWith('**')) node.append(element('strong', part.slice(2,-2)));
      else if (part.startsWith('`') && part.endsWith('`')) node.append(element('code',part.slice(1,-1)));
      else node.append(document.createTextNode(part));
    }
  }
  function markdown(node, text) {
    let list = null;
    const lines=String(text).split('\n');
    for (let index=0; index<lines.length; index++) {
      const line=lines[index];
      if (line.includes('|') && /^\s*\|?\s*:?-{3,}/.test(lines[index+1] || '')) {
        const split=row=>row.trim().replace(/^\||\|$/g,'').split('|').map(cell=>cell.trim());
        const columns=split(line);
        const rows=[];
        index+=2;
        while(index<lines.length && lines[index].includes('|')) {
          const values=split(lines[index]);
          rows.push(Object.fromEntries(columns.map((column,i)=>[column,values[i] || ''])));
          index++;
        }
        index--;
        if(rows.length) table(node,rows);
        list=null;
        continue;
      }
      if (!line.trim()) { list = null; continue; }
      const match = line.match(/^(\d+\.|[-*])\s+(.+)$/);
      if (match) {
        const type = /\d/.test(match[1]) ? 'ol' : 'ul';
        if (!list || list.tagName.toLowerCase() !== type) { list = element(type); node.append(list); }
        const li = element('li'); inline(li,match[2]); list.append(li);
      } else {
        list = null;
        const paragraph = element(line.startsWith('#') ? 'h4' : 'p');
        inline(paragraph,line.replace(/^#+\s*/,'')); node.append(paragraph);
      }
    }
  }
  const label = value => String(value).replaceAll('_',' ').replace(/^./, char => char.toUpperCase());
  function table(container, rows) {
    if (!rows.length) { container.append(element('p','No matching records.')); return; }
    const columns = [...new Set(rows.flatMap(row => Object.keys(row)))].slice(0,20);
    const scroll = element('div',undefined,'ambasa-ai-table-scroll');
    const grid = element('table',undefined,'ambasa-ai-table');
    const head = element('tr');
    columns.forEach(column => head.append(element('th',label(column))));
    grid.append(head);
    rows.forEach(row => {
      const tr = element('tr');
      columns.forEach(column => tr.append(element('td',row[column] == null ? '—' : typeof row[column] === 'object' ? JSON.stringify(row[column]) : String(row[column]))));
      grid.append(tr);
    });
    scroll.append(grid); container.append(scroll);
  }
  function dataView(container, data) {
    for (const [key, value] of Object.entries(data)) {
      container.append(element('div',label(key),'ambasa-ai-data-label'));
      if (Array.isArray(value)) table(container,value);
      else if (value && typeof value === 'object') table(container,Object.entries(value).map(([metric, amount])=>({metric:label(metric),value:amount})));
      else container.append(element('div',String(value ?? '—')));
    }
  }
  function safeLink(value) {
    if(typeof value!=='string' || !value.startsWith('/') || value.startsWith('//')) return false;
    const url=new URL(value,location.origin);
    if(url.origin!==location.origin || url.hash || url.username || url.password) return false;
    if(!/^\/admin\/[a-z0-9/-]+$/.test(url.pathname)) return false;
    if(!url.search) return true;
    if(url.pathname==='/admin/bookings') return url.search==='?all=0';
    if(url.pathname!=='/admin/reports' && url.pathname!=='/admin/finances') return false;
    for(const [key,val] of url.searchParams) {
      if(key==='tab' && ['sales_collection','sales','daily','expenses'].includes(val)) continue;
      if(['sale_date','from','to'].includes(key) && /^\d{4}-\d{2}-\d{2}$/.test(val)) continue;
      return false;
    }
    return true;
  }
  function message(role, text, options = {}) {
    const node = element('div',undefined,'ambasa-ai-message '+role);
    if (options.result_status==='completed') node.append(element('strong','Operation completed'));
    if (role === 'user' || role === 'error') node.textContent = text;
    else markdown(node,text);
    for (const source of options.sources || []) {
      const details = element('details',undefined,'ambasa-ai-source');
      details.open=root.dataset.breakdown==='open';
      details.append(element('summary','Live data · '+label(source.tool)));
      dataView(details,source.data); node.append(details);
    }
    if (safeLink(options.link)) {
      const link = element('a',options.link_label ? options.link_label+' ↗' : 'Open in dashboard ↗','ambasa-ai-action'); link.href = options.link; node.append(link);
    }
    if (options.confirmation) {
      const confirmation = options.confirmation;
      node.append(element('p',confirmation.summary));
      const privateForm=element('form',undefined,'ambasa-ai-private-form');
      if (Array.isArray(confirmation.form)) {
        privateForm.append(element('p','Complete these details privately. They are sent directly to the booking system.'));
        for (const field of confirmation.form) {
          const caption=element('label',field.label);
          const control=element(field.type==='select'?'select':'input');
          control.name=field.name;
          control.required=!field.optional;
          if (field.type==='select') {
            for (const [value,text] of Object.entries(field.options || {})) {
              const option=element('option',text); option.value=value; control.append(option);
            }
          } else {
            control.type=field.type;
            if (field.type==='number') { control.min='0'; control.step='0.01'; }
            else if(field.max) control.maxLength=field.max;
            if (field.value!==undefined) control.value=field.value;
          }
          caption.append(control); privateForm.append(caption);
        }
        const payment=privateForm.elements.namedItem('payment');
        const amount=privateForm.elements.namedItem('amount_paid');
        if (payment && amount) {
          payment.addEventListener('change',()=>{
            if(payment.value==='reserve'){amount.value='0';amount.readOnly=true;}
            else {amount.value='';amount.readOnly=false;}
          });
        }
        privateForm.autocomplete='off';
        node.append(privateForm);
      }
      const confirm = element('button','Confirm action','ambasa-ai-action confirm');
      const cancel = element('button','Cancel','ambasa-ai-action');
      confirm.type = cancel.type = 'button';
      const perform = async operation => {
        if (busy) return;
        if (operation==='confirm' && !privateForm.reportValidity()) return;
        confirm.disabled = cancel.disabled = true;
        const values=Object.fromEntries(new FormData(privateForm).entries());
        // Remove personal details from the visible chat once submitted.
        privateForm.remove();
        await submit({operation,confirmation:confirmation.token,form:operation==='confirm'?values:{}});
      };
      confirm.addEventListener('click',()=>perform('confirm'));
      cancel.addEventListener('click',()=>perform('cancel'));
      node.append(confirm,cancel);
    }
    thread.append(node);
    thread.scrollTop = thread.scrollHeight;
  }
  function setBusy(value) {
    busy = value; progress.hidden = !value;
    form.querySelector('button').disabled = value;
    document.getElementById('ambasa-ai-clear').disabled = value;
    prompts.querySelectorAll('button').forEach(button=>button.disabled=value);
  }
  async function request(body) {
    const response = await fetch(root.dataset.endpoint,{
      method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':root.dataset.token},
      body:JSON.stringify(body)
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.error || 'The assistant is temporarily unavailable.');
    return result;
  }
  function welcome() {
    message('assistant','Hello, I’m Ambasa AI. Ask me about the records and workflows available to your account.');
  }
  async function submit(body) {
    if (busy) return;
    if (body.operation === 'message') {
      message('user',body.message); input.value=''; prompts.hidden=true;
    }
    setBusy(true);
    try {
      const result = await request(body);
      const modes={local:'Live tools · local mode',guidance:'System guidance · verified',verified:'Verified system data',provider:'AI assistant · connected'};
      if(modes[result.mode]) document.getElementById('ambasa-ai-mode').textContent=modes[result.mode];
      message('assistant',result.answer,result);
    } catch (error) {
      message('error',error.message || 'Connection failed. Please try again.');
    } finally { setBusy(false); }
  }
  async function open() {
    panel.hidden=false; launch.setAttribute('aria-expanded','true');
    input.focus();
    if (loaded || busy) return;
    setBusy(true);
    try {
      const result=await request({operation:'history'});
      document.getElementById('ambasa-ai-mode').textContent=result.configured?'AI assistant · configured':'Live tools · local mode';
      thread.replaceChildren();
      if (result.history.length) {
        result.history.forEach(item=>message(item.role,item.content,item));
        if (result.confirmation) message('assistant','You have a pending action to review.',{confirmation:result.confirmation});
        prompts.hidden=true;
      } else welcome();
      loaded=true;
    } catch (error) { message('error',error.message); }
    finally { setBusy(false); }
  }
  function close() { panel.hidden=true; launch.setAttribute('aria-expanded','false'); launch.focus(); }
  launch.addEventListener('click',()=>panel.hidden?open():close());
  document.getElementById('ambasa-ai-close').addEventListener('click',close);
  root.addEventListener('keydown',event=>{if(event.key==='Escape' && !panel.hidden) close();});
  form.addEventListener('submit',event=>{
    event.preventDefault();
    const value=input.value.trim(); if (value) submit({operation:'message',message:value});
  });
  input.addEventListener('keydown',event=>{
    if (event.key==='Enter' && !event.shiftKey && !event.isComposing) {event.preventDefault();form.requestSubmit();}
  });
  prompts.querySelectorAll('button').forEach(button=>button.addEventListener('click',()=>submit({operation:'message',message:button.textContent})));
  document.getElementById('ambasa-ai-clear').addEventListener('click',async()=>{
    if (busy) return;
    setBusy(true);
    try {
      await request({operation:'clear'}); thread.replaceChildren(); prompts.hidden=false; welcome(); input.focus();
    } catch (error) {message('error',error.message);}
    finally {setBusy(false);}
  });
  if (new URLSearchParams(location.search).get('ambasa-ai')==='open') open();
})();
