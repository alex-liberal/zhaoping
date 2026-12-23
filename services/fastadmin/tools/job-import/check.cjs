// 用完整应用的 SelectPage 和真实新增表单结构，在隔离页面读取合成文档，不请求生产接口。
const {chromium} = require(process.env.PW_MODULE || 'playwright');
const {zipSync,strToU8} = require('fflate');
const CFB = require('cfb');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const lines = ['职位名称：仓库主管','招聘人数：3人','工作性质：全职','薪资：6-8K/月','岗位职责：负责库存盘点','联系人：测试员','联系电话：13800000000','邮箱：test@example.invalid'];
function docx(rows) {
    const xml = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'+
        rows.map(s=>'<w:p><w:r><w:t>'+s+'</w:t></w:r></w:p>').join('')+'</w:body></w:document>';
    return Buffer.from(zipSync({'word/document.xml':strToU8(xml)}));
}
// 构造单片段的 Word 二进制正文，覆盖旧版 DOC 的字符偏移和表流。
function doc() {
    const file = CFB.utils.cfb_new();
    const text = lines.join('\r');
    const word = Buffer.alloc(4096);
    word.writeUInt16LE(0xa5ec);
    word.writeUInt32LE(text.length,76);
    word.write(text,1024,'utf16le');
    const table = Buffer.alloc(4096);
    table[0]=2;
    table.writeUInt32LE(16,1);
    table.writeUInt32LE(text.length,9);
    table.writeUInt32LE(1024,15);
    CFB.utils.cfb_add(file,'WordDocument',word);
    CFB.utils.cfb_add(file,'0Table',table);
    return CFB.write(file,{type:'buffer'});
}
(async()=>{
    const browser = await chromium.launch({channel:'msedge'});
    try {
        const page=await browser.newPage();
        page.setDefaultTimeout(6000);
        page.on('pageerror',e=>console.error(e.stack));
        const requests=[];
        const template=fs.readFileSync('../../application/admin/view/xilujob/job/add.html','utf8');
        const html=template.slice(template.indexOf('<form'),template.indexOf('</form>')+7)
            .replace(/\{:build_radios.*\}/,'<input type="radio" name="row[type]" value="1">')
            ;
        await page.route('**/*',async route=>{
            const url=new URL(route.request().url());
            if(url.pathname==='/') return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
            if(url.pathname.startsWith('/assets/js/job-import/')) return route.fulfill({path:process.argv[2]+'/public'+url.pathname,contentType:'application/javascript'});
            requests.push(url.pathname);
            await route.abort();
        });
        await page.setContent(lines.map(t=>'<p>'+t+'</p>').join(''));
        const pdf=await page.pdf();
        for(const [ext,buffer] of [['docx',docx(lines)],['doc',doc()],['pdf',pdf]]) {
            await page.goto('http://localhost/');
            for(const asset of ['jquery/dist/jquery.min.js','bootstrap/dist/js/bootstrap.min.js','bootstrap-select/dist/js/bootstrap-select.min.js','fastadmin-selectpage/selectpage.js']) {
                await page.addScriptTag({path:process.argv[2]+'/public/assets/libs/'+asset});
            }
            await page.evaluate(()=>window.jQuery(".selectpicker").selectpicker());
            assert(await page.isDisabled('#job-import'));
            await page.evaluate(()=>$('#c-company_id').removeAttr('data-source').selectPage({data:[{id:'7',company_name:'合成企业'}],showField:'company_name',keyField:'id'}));
            await page.addStyleTag({content:'.sp_container{position:relative}.sp_result_area{position:absolute;display:none}'}); await page.click('#c-company_id_text');
            await page.getByText('合成企业',{exact:true}).first().click();
            assert(await page.isEnabled('#job-import'));
            await page.fill('#c-contact_person','保留原值');
            const load=async data=>{
                const chosen=page.waitForEvent('filechooser');
                await page.click('#job-import');
                await (await chosen).setFiles({name:'岗位.'+ext,mimeType:'application/octet-stream',buffer:data});
                await page.waitForFunction(()=>!document.querySelector('#job-import').disabled);
                return page.innerText('#job-import-status');
            };
            if(ext==='docx') {
                // 在文件选取期间更换发布者，旧文件不得回填。
                const pending = page.waitForEvent('filechooser');
                await page.click('#job-import');
                await page.evaluate(()=>document.querySelector('#c-company_id').value='8');
                await (await pending).setFiles({name:'切换.docx',mimeType:'application/octet-stream',buffer});
                assert.match(await page.innerText('#job-import-status'),/发布者已变更/);
                await page.evaluate(()=>document.querySelector('#c-company_id').value='7');
                assert.match(await load(docx([...lines,...lines])),/多个岗位/);
                assert.match(await load(Buffer.from('无效')),/无法读取/);
                assert.equal(await page.inputValue('#c-job_name'),'');
            }
            console.log(ext,await load(buffer));
            for(const [field,value] of Object.entries({job_name:'仓库主管',num:'3',salary_min:'6000',salary_max:'8000',salary_type:'3',contact_person:'保留原值',contact_phone:'13800000000',responsibility:'岗位职责：负责库存盘点',contact_email:'test@example.invalid',company_id:'7'})) {
                assert.equal(await page.inputValue('#c-'+field),value,field);
            }
            assert(await page.isChecked('[name="row[type]"]'));
        }
        assert.deepEqual(requests,[]);
        console.log('PASS DOCX DOC PDF、选择发布者、无覆盖、异常拒绝、无外发');
    } finally { await browser.close(); }
})().catch(e=>{console.error(e);process.exitCode=1});
