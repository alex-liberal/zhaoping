// 仅在新增职位表单加载。文件没有表单字段名，解析结果沿用原有表单校验和提交。
const form = document.querySelector('#add-form');
const picker = form.querySelector('#job-document');
const button = form.querySelector('#job-import');
const status = form.querySelector('#job-import-status');
const publisher = () => form.querySelector('#c-company_id.sp_hidden')?.value || '';
const message = text => { status.textContent = text; };
let busy = false;
let generation = 0;
function sync() {
    button.disabled = busy || !publisher();
}
form.addEventListener('reset', () => {
    generation++;
    message('');
    setTimeout(sync);
});
// SelectPage 会用隐藏 ID 替换原输入框。只认选中的 ID，忽略自由输入的检索词。
new MutationObserver(sync).observe(form.querySelector('#c-company_id').closest('.form-group'), {subtree:true, childList:true, attributes:true, attributeFilter:['value']});
let selectedPublisher = '';
button.onclick = () => {
    selectedPublisher = publisher();
    if (selectedPublisher && !busy) picker.click();
};
sync();

async function pdfText(bytes) {
    const pdf = await import('./pdf.js');
    pdf.GlobalWorkerOptions.workerSrc = new URL('./pdf.worker.js',import.meta.url).href;
    const task = pdf.getDocument({data:bytes, isEvalSupported:false, useWasm:false, verbosity:0});
    try {
        const doc = await task.promise;
        if (doc.numPages>30) throw new RangeError();
        let result = '';
        for (let i=1;i<=doc.numPages;i++) {
            const page = await doc.getPage(i);
            const lines = await page.getTextContent();
            for (const item of lines.items) {
                result += (item.str || '') + (item.hasEOL ? '\n':'');
                if (result.length>100000) throw new RangeError();
            }
            result += '\n';
            page.cleanup();
        }
        return result;
    } finally {
        await task.destroy();
    }
}

function wordText(bytes,ext) {
    return new Promise((resolve,reject) => {
        const worker = new Worker(new URL('./word.js',import.meta.url));
        const timer = setTimeout(fail,10000);
        function fail() {
            clearTimeout(timer);
            worker.terminate();
            reject(Error());
        }
        worker.onerror = fail;
        worker.onmessage = ({data}) => {
            clearTimeout(timer);
            worker.terminate();
            if (data.text) return resolve(data.text);
            if (!data.xml || /<!DOCTYPE/i.test(data.xml)) return fail();
            const xml = new DOMParser().parseFromString(data.xml,'application/xml');
            if (xml.querySelector('parsererror')) return fail();
            const paragraphs = Array.from(xml.getElementsByTagNameNS('*','p'));
            resolve(paragraphs.map(p => Array.from(p.getElementsByTagNameNS('*','t'),t=>t.textContent).join('')).join('\n'));
        };
        worker.postMessage({bytes,ext},[bytes.buffer]);
    });
}

// 将常用标签及其同义词映射到允许填入的字段，遇到重复岗位停止，避免串岗。
function extract(raw) {
    const labels = {
        job_name:'职位名称|岗位名称|招聘岗位|招聘职位|岗位|职位|工种',
        num:'招聘人数|需求人数|招聘名额|人数',
        type:'工作性质|职位类型|岗位类型|用工类型|类型',
        pay:'薪资待遇|薪资范围|薪酬待遇|工资待遇|薪资|工资|月薪|日薪|时薪|待遇',
        education_level_id:'学历要求|学历', work_experience_id:'工作经验|经验要求|工作年限',
        contact_person:'联系人|招聘负责人', contact_phone:'联系电话|联系方式|手机号码|电话|手机',
        contact_email:'联系邮箱|电子邮箱|简历投递邮箱|邮箱',
        responsibility:'岗位职责|职位描述|工作内容|岗位描述|任职要求|岗位要求|职位要求|招聘要求|福利待遇',
        skip:'公司名称|招聘单位|公司简介|工作地点|工作地址|工作时间|联系地址|报名方式|截止时间'
    };
    const text = raw.normalize('NFKC').replace(/\r\n?/g,'\n').replace(/[ \t]+/g,' ').trim();
    const tags = Object.entries(labels).flatMap(([key,names]) => names.split('|').map(name=>[name,key]));
    const pattern = new RegExp('(?:^|[\\n ;,。]) *(?:【|\\[)?('+tags.map(t=>t[0]).join('|')+')(?:】|\\])?(?: *: *| +|\\n|$)','g');
    const matches = [...text.matchAll(pattern)];
    const fields = {};
    const notes = [];
    for (const [i,m] of matches.entries()) {
        const key = tags.find(t=>t[0]===m[1])[1];
        const part = text.slice(m.index+m[0].length,matches[i+1]?.index).trim();
        if (!part || key==='skip') continue;
        if (key==='responsibility') { notes.push(m[1]+'：'+part); continue; }
        if (key==='job_name' && fields.job_name) return null;
        fields[key] = (key==='pay'?m[1]+':':'') + part.split('\n')[0].trim();
    }
    // 兼容常见的简短招聘启事，无法判断归属时不拼接多个岗位。
    if (text.match(/^(?:诚聘|招聘)\s*:?\s*.{2,25}?\s*\d+\s*[名人]$/gm)?.length>1) return null;
    const title = text.split('\n')[0].match(/^(?:诚聘|招聘)\s*[:：]?\s*(.{2,25}?)\s*(\d+)\s*[名人]$/);
    if (title && !fields.job_name) { fields.job_name=title[1]; fields.num=title[2]; }
    fields.num = fields.num?.match(/^(\d{1,5})\s*[人名]?$/)?.[1];
    const inline = fields.job_name?.match(/^(.{2,30}?)\s*(\d+)\s*[人名]$/);
    if (inline && !fields.num) { fields.job_name = inline[1].trim(); fields.num = inline[2]; }
    if (!fields.pay) {
        const salary = text.match(/(?:月薪|日薪|时薪)?\s*\d+(?:\.\d+)?[万kK]?\s*[-~至—–]\s*\d+(?:\.\d+)?[万kK]?(?:元?\/(?:月|天|小时))?/g);
        if (salary?.length===1 && /薪|\/|[kK]/.test(salary[0])) fields.pay = salary[0].trim().replace(/^(月薪|日薪|时薪)?\s*/, '$1:');
    }
    if (!fields.type && !(text.includes('全职') && text.includes('兼职'))) fields.type = text.match(/全职|兼职/)?.[0];
    fields.contact_phone = (fields.contact_phone||text).match(/(?<!\d)(?:1[3-9]\d{9}|0\d{2,3}-\d{7,8})(?!\d)/)?.[0];
    fields.contact_email = (fields.contact_email||text).match(/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/)?.[0];
    if (!notes.length && fields.job_name) {
        const body = text.split('\n').filter(line=>line.trim() && !line.includes(fields.job_name) &&
            !tags.some(([name])=>line.startsWith(name)) && !/@|1[3-9]\d{9}/.test(line));
        if (body.length) notes.push(body.join('\n'));
    }
    fields.responsibility = notes.join('\n');
    return fields;
}

// 不替换管理员已录入的值，动态下拉框仅按当前选项精确匹配。
function fill(fields) {
    const done = [];
    const get = key => form.querySelector('#c-'+key);
    function set(key,value,label) {
        const el = get(key);
        if (!el || el.value || !value || el.disabled || (el.maxLength>0 && value.length>el.maxLength)) return;
        el.value = value;
        el.dispatchEvent(new Event('change',{bubbles:true}));
        if (el.tagName==='SELECT' && window.jQuery?.fn.selectpicker) window.jQuery(el).selectpicker('refresh');
        done.push(label);
    }
    set('job_name',fields.job_name,'职位名称');
    if (+fields.num>0) set('num',fields.num,'人数');
    set('responsibility',fields.responsibility,'职位描述');
    set('contact_person',fields.contact_person,'联系人');
    set('contact_phone',fields.contact_phone,'电话');
    set('contact_email',fields.contact_email,'邮箱');
    for (const [key,label] of [['education_level_id','学历'],['work_experience_id','经验']]) {
        const option = Array.from(get(key).options).find(o=>o.text.trim()===fields[key]);
        if (option) set(key,option.value,label);
    }
    const type = {'兼职':2,'全职':1}[fields.type];
    if (type && !form.querySelector('[name="row[type]"]:checked')) {
        form.querySelector('[name="row[type]"][value="'+type+'"]')?.click();
        done.push('类型');
    }
    const pay = (fields.pay || '').replace(/\s/g,'');
    if (!get('salary_type').value && !get('salary_min').value && !get('salary_max').value) {
        const unit = /时薪|小时|\/时/.test(pay)?'1':/日薪|\/天|\/日/.test(pay)?'2':/月薪|月|[kK]/.test(pay)?'3':'';
        const range = pay.match(/:(\d+(?:\.\d+)?)\s*([kK万]?)\s*[-~至—–]\s*(\d+(?:\.\d+)?)\s*([kK万]?)/);
        const multiplier = s=>s==='万'?10000:s?1000:1;
        if (pay.endsWith(':面议')) set('salary_type','0','面议');
        else if (range && unit) {
            const low = +range[1]*multiplier(range[2]||range[4]);
            const high = +range[3]*multiplier(range[4]||range[2]);
            if (low>0 && high>=low && Number.isSafeInteger(low) && Number.isSafeInteger(high)) {
                set('salary_type',unit,'结算方式');
                set('salary_min',String(low),'最低薪资');
                set('salary_max',String(high),'最高薪资');
            }
        }
    }
    return done;
}

picker.onchange = async () => {
    const file = picker.files[0];
    picker.value = '';
    const id = publisher();
    if (!file || !id || busy) return;
    if (id !== selectedPublisher) return message('发布者已变更，请重新导入。');
    const ext = file.name.split('.').pop().toLowerCase();
    if (!['pdf','doc','docx'].includes(ext) || !file.size || file.size>10485760) return message('请选择 10 MB 以内的 PDF、DOC 或 DOCX 文件。');
    const token = ++generation;
    busy = true;
    sync();
    message('正在读取文档…');
    try {
        const bytes = new Uint8Array(await file.arrayBuffer());
        const text = await (ext==='pdf' ? pdfText(bytes) : wordText(bytes,ext));
        if (token!==generation) return;
        if (publisher()!==id) return message('发布者已变更，请重新导入。');
        if (!text.trim()) return message('未读取到文字，请先将扫描件转为可复制文字的文档。');
        if (text.length>100000) throw new RangeError();
        const fields = extract(text);
        if (!fields) return message('检测到多个岗位，请每次导入一个岗位。');
        const done = fill(fields);
        message((done.length?'已填入'+done.join('、')+'。请核对并补齐空白项。':'没有可填入的空白项，请检查文档中是否标明职位名称、招聘人数等。')+
            (fields.responsibility.length>500?' 职位描述超过 500 字，请手动精简填写。':''));
    } catch (err) {
        if (token===generation) message(err instanceof RangeError?'请控制在 30 页、10 万字以内。':'无法读取，请使用未加密的 PDF 或 Word 文档，旧版 Word 可另存为 DOCX。');
    } finally {
        busy = false;
        sync();
    }
};
