import {readFileSync, writeFileSync, mkdirSync, copyFileSync} from 'node:fs';

// Only export public content. PHP and the database stay on the application host.
const read = path => readFileSync(path, 'utf8');
mkdirSync('dist/assets/images', {recursive:true});
mkdirSync('dist/assets/css', {recursive:true});
const copy = name => copyFileSync('assets/images/'+name, 'dist/assets/images/'+name);
copy('logo_green.png');
const cards = [];
for (const line of read('database/schema.sql').split('\n')) {
  const row = line.match(/^\(\d+, '([^']+)', .*?, (\d+)\.00, (\d+)\.00, '([a-z-]+\.png)', '[a-z-]+\.png', 1, NOW\(\)\)/);
  if (!row) continue;
  const [,name,regular,tall,image] = row;
  copy(image);
  cards.push(`<article><img src="/assets/images/${image}" alt="" loading="lazy">
    <h3>${name.replaceAll('&','&amp;').replaceAll('<','&lt;')}</h3>
    Regular ₱${regular} · Tall ₱${tall}</article>`);
}
if (cards.length !== 12) throw Error('Check menu export against database/schema.sql');
const hero = read('public/index.php').split('<section id="portals">')[0]
  .replaceAll('../assets/', '/assets/')
  .replaceAll('index.php','/')
  .replaceAll('customer/drinks.php','#menu')
  .replaceAll('customer/inquiry.php','#events')
  .replace('<a href="#portals">Portals</a>','')
  .replace(/<a class="login".*?<\/a>/,'<a class="login" href="#branches">Our branches</a>')
  .replace('Order now','View menu')
  .replace('Book an event','Event inquiries')
  .replace('order from','visit')
  .replace('class="branches"','class="branches" id="branches"');
const html = hero + `
<section id="menu"><h2>Our menu</h2>
<p>Order in person at SM Fairview or SM San Jose del Monte.</p>
<div class="menu-grid">${cards.join('\n')}</div></section>
<section id="events"><h2>Planning an event?</h2>
<p>Send us your event date, location and guest count to ask about a Jessie Cane juice stall.</p>
<a class="primary" href="mailto:events@jessiecane.com?subject=Event%20inquiry">events@jessiecane.com</a></section>
</main><footer>© ${new Date().getFullYear()} Jessie Cane Juicebar <a href="#">Back to top ↑</a></footer>
</body></html>`;
if (/<\?|\.php/.test(html)) throw Error('Unexpected PHP in public export');
writeFileSync('dist/index.html',html);
writeFileSync('dist/assets/css/home.css',read('assets/css/home.css').replaceAll('#portals','#menu')+`
#menu p,#events p{max-width:100%}
.menu-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,255px),1fr));gap:20px}
article{text-align:center;background:white;border:1px solid #dae4d4;padding:20px 8px 26px;border-radius:20px}
article img{width:100%;height:210px;object-fit:contain}
article h3{margin:4px 0;font-size:20px}
#events{text-align:center;padding:56px 5%;background:#eef6d6}
@media(max-width:850px){nav{justify-content:center;gap:28px}}
`);
