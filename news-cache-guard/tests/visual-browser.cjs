/* Browser smoke test for the actual isolated WordPress dashboard.
 * Playwright is CI-only; it is not a plugin runtime dependency.
 */
const assert = require('node:assert/strict');
const { chromium } = require(process.env.NCG_PLAYWRIGHT_MODULE || 'playwright');
(async () => {
  const browser = await chromium.launch({headless:true});
  try {
    const page = await browser.newPage({viewport:{width:1440,height:1000},acceptDownloads:true});
    const errors=[];
    page.on('pageerror', e => errors.push(e.message));
    await page.goto('http://localhost:8080/wp-login.php');
    await page.locator('#user_login').fill('admin');
    await page.locator('#user_pass').fill('ci_password_do_not_reuse');
    await page.locator('#wp-submit').click();
    await page.waitForURL(/wp-admin/);
    const dashboard='http://localhost:8080/wp-admin/tools.php?page=newsroom-guard&tab=overview';
    await page.goto(dashboard);
    assert.equal(await page.locator('.nrg-nav-link').count(),6,'Six primary navigation groups');
    assert.equal(await page.locator('#ncgv-console').count(),0,'Overview does not fetch diagnostics');
    await page.goto(dashboard.replace('tab=overview','tab=metrics'));
    assert.equal(await page.locator('#ncgv-auto').isChecked(),false,'Automatic metrics refresh off by default');
    await page.locator('.ncgv-card').first().waitFor({timeout:30000});
    assert.ok(await page.locator('.ncgv-chart').count()>0,'Actual sampled chart rendered');
    assert.ok(await page.locator('.ncgv-empty').count()>0,'Unavailable data renders empty state');
    const headings=await page.locator('.ncgv-card h3').allTextContents();
    assert.ok(headings.includes('Bot protection module'),'Plugin-specific module state present');
    assert.ok(!headings.some(x=>/CPU utilization|RAM utilization|Disk utilization|Redis throughput|Database probe latency|Bandwidth|Origin response time/i.test(x)),'Server metrics absent');
    const widgetLabels=await page.locator('#ncgv-widget-options label').allTextContents();
    assert.ok(!widgetLabels.some(x=>/CPU utilization|RAM utilization|Disk utilization|Redis throughput|Database probe latency/i.test(x)),'Retired widgets cannot be restored');
    await page.locator('#ncgv-theme').selectOption('dark');
    assert.equal(await page.locator('.nrg-app').getAttribute('data-ncgv-theme'),'dark');
    await page.locator('#ncgv-period').selectOption('604800');
    const count=await page.locator('.ncgv-card').count();
    await page.locator('.ncgv-widgets summary').click();
    await page.locator('#ncgv-widget-options input').first().uncheck();
    assert.equal(await page.locator('.ncgv-card').count(),count-1);
    await page.reload();
    await page.locator('.ncgv-card').first().waitFor();
    assert.equal(await page.locator('.nrg-app').getAttribute('data-ncgv-theme'),'dark');
    assert.equal(await page.locator('.ncgv-card').count(),count-1);
    const download=page.waitForEvent('download');
    await page.locator('.ncgv-controls').getByRole('link',{name:'CSV',exact:true}).click();
    assert.equal((await download).suggestedFilename(),'newsroom-metrics.csv');
    await page.setViewportSize({width:390,height:844});
    const mobile=await page.locator('.ncgv-console').evaluate(e=>({
      width:e.clientWidth,scroll:e.scrollWidth,
      columns:getComputedStyle(e.querySelector('.ncgv-card-grid')).gridTemplateColumns.split(' ').length
    }));
    assert.equal(mobile.columns,1,'Mobile cards stack');
    assert.ok(mobile.scroll<=mobile.width+2,'No console horizontal overflow');
    assert.deepEqual(errors,[],'No browser JavaScript errors');
    console.log('PASS: WordPress dashboard browser, chart, empty state, theme, widgets, export, mobile');
  } finally { await browser.close(); }
})().catch(error=>{ console.error(error);process.exitCode=1; });
