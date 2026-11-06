const { chromium } = require(process.env.PW_MODULE);
const { createServer } = require("vite");
const assert = require("node:assert/strict");
(async () => {
 const server = await createServer({configFile:false,root:"dist/build/h5",server:{host:"127.0.0.1",port:0}});
 await server.listen();
 let browser;
 try {
  browser = await chromium.launch({channel:"msedge",headless:true});
  for (const width of [320,390]) {
   const page = await browser.newPage({viewport:{width,height:844},isMobile:true,hasTouch:true});
   page.setDefaultTimeout(5000);
   const errors = [];
   page.on("pageerror", error => errors.push(error.message));
   await page.goto("http://127.0.0.1:"+server.httpServer.address().port);
   // uni-app 的输入组件包裹了原生输入框，填值时定位内层 input。
   const input = page.locator("uni-input input");
   const count = n => page.getByText("共 "+n+" 个岗位",{exact:true}).waitFor();
   await count(4);
   await page.getByText("麒麟区",{exact:true}).click();
   await count(2);
   await input.fill("设备");
   await count(1);
   await page.getByText("查看详情",{exact:true}).click();
   await page.getByText(/负责设备巡检/).waitFor();
   await page.getByText("收起详情",{exact:true}).click();
   assert.equal(await page.getByText(/负责设备巡检/).count(),0);
   await input.fill("不匹配");
   await count(0);
   await page.getByText(/没有匹配岗位/).waitFor();
   await page.getByText("重置筛选",{exact:true}).click();
   await count(4);
   assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
   assert.deepEqual(errors,[]);
   console.log(width+"px：交互及布局通过");
   await page.close();
  }
 } finally {
  if (browser) await browser.close();
  await server.close();
 }
})().catch(error => {console.error(error);process.exitCode=1});
