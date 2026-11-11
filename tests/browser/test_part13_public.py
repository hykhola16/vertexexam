"""Static public HTML/CSS renders at mobile/tablet/desktop effective widths.

No API is requested; live network/Laravel/SEO crawler tests are NOT performed.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[2]
PAGES=('index','features','exams','pricing','about','contact','help','privacy','terms','refunds')
WIDTHS=(320,390,768,1024,1280,1920)
def main():
 css=(ROOT/'web/assets/site.css').read_text()
 with sync_playwright() as p:
  browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
  total=0
  for width in WIDTHS:
   page=browser.new_page(viewport={'width':width,'height':860})
   page.route('**/*', lambda route: route.abort())  # avoid network-dependent load stalls
   for name in PAGES:
    source=(ROOT/'web'/f'{name}.html').read_text()
    html=source.replace('<link rel="stylesheet" href="./assets/site.css">','<style>'+css+'</style>')
    html=html.replace('<script src="./config.js"></script><script type="module" src="./assets/public-site.js"></script>','')
    page.set_content(html,wait_until='load')
    assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth + 2'),f'Horizontal overflow: {name}@{width}px'
    assert page.locator('main h1').count()>0,f'Missing primary heading: {name}'
    assert page.locator('meta[name="description"]').count()==1,f'Missing description: {name}'
    assert page.locator('link[rel="canonical"]').count()==1,f'Missing canonical: {name}'
    assert page.locator('a[href^="/student"]').count()>0,f'No student CTA: {name}'
    total+=1
   page.close()
  browser.close()
 print(f'PART13 PUBLIC BROWSER PASS: {total} page/viewport combinations; static CSS, no live server')
if __name__=='__main__':main()
