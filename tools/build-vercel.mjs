import {readFileSync, writeFileSync, mkdirSync, copyFileSync} from 'node:fs';

// Only export public content. PHP and the database stay on the application host.
const read = path => readFileSync(path, 'utf8');
mkdirSync('dist/assets/images', {recursive:true});
mkdirSync('dist/assets/css', {recursive:true});
// Demo assets must come from the same PHP release as its templates.
const connected = JSON.parse(read('vercel.json')).rewrites?.some(r => r.source === '/public/:path*');
if (connected && !process.argv.includes('--portfolio')) {
  writeFileSync('dist/index.html', '<a href="/public/index.php">Open the Jessie Cane school demo</a>');
  process.exit(0);
}
const copy = name => copyFileSync('assets/images/'+name, 'dist/assets/images/'+name);
copy('logo_green.png');
copy('event_stall1.jpg');
const cards = [];
for (const line of read('database/schema.sql').split('\n')) {
  const row = line.match(/^\(\d+, '([^']+)', .*?, (\d+)\.00, (\d+)\.00, '([a-z-]+\.png)', '[a-z-]+\.png', 1, NOW\(\)\)/);
  if (!row) continue;
  const [,name,regular,tall,image] = row;
  copy(image);
  cards.push(`<article><img src="/assets/images/${image}" alt="" loading="lazy">
    <h3>${name.replaceAll('&','&amp;').replaceAll('<','&lt;')}</h3>
    <div class="prices"><span>Regular <strong>₱${regular}</strong></span><span>Tall <strong>₱${tall}</strong></span></div></article>`);
}
if (cards.length !== 12) throw Error('Check menu export against database/schema.sql');
const hero = read('public/index.php').split('<section id="portals">')[0]
  .replaceAll('../assets/', '/assets/')
  .replaceAll('index.php','/')
  .replaceAll('customer/drinks.php','#menu')
  .replaceAll('customer/inquiry.php','#events')
  .replace('<a href="#portals">Portals</a>','<a href="#features">Project</a>')
  .replace(/<a class="login".*?<\/a>/,'<a class="login" href="#branches">Our branches</a>')
  .replace('Order now','View menu')
  .replace('Book an event','Explore project')
  .replace('class="secondary" href="#events"', 'class="secondary" href="#features"')
  .replace('Pick your flavor and order from either branch.', 'Explore the menu for two branches in one ordering system.')
  .replace('class="branches"','class="branches" id="branches"');
const html = hero + `
<section id="menu"><h2>Our menu</h2>
<p>Sample prices for the Fairview and San Jose del Monte branches.</p>
<div class="menu-grid">${cards.join('\n')}</div></section>
<section id="events"><img src="/assets/images/event_stall1.jpg" loading="lazy" alt="Jessie Cane juice stall at an event"><div><div class="eyebrow">Events</div><h2>Event inquiries</h2>
<p>The project also shows how a customer can request a juice stall for an event and how staff can review the inquiry.</p>
</div></section>
<section id="features"><h2>One system, three portals</h2>
<p>This public preview shows the menu. The private school demo connects both branches with PHP and MySQL.</p>
<div class="links">
<div><h3>Customer</h3><p>Sign in with email or Google, customize drinks, choose a branch and try simulated checkout or PayMongo test mode when enabled.</p></div>
<div><h3>Cashier</h3><p>Use a one-time code to sign in, manage branch orders and record walk-in sales.</p></div>
<div><h3>Admin</h3><p>Approve cashier access, manage drinks and stock, review inquiries and compare branch sales.</p></div>
</div></section>
</main><footer>© ${new Date().getFullYear()} Jessie Cane Juicebar <a href="#">Back to top ↑</a></footer>
</body></html>`;
if (/<\?|\.php/.test(html)) throw Error('Unexpected PHP in public export');
writeFileSync('dist/index.html',html);
writeFileSync('dist/assets/css/home.css',read('assets/css/home.css').replaceAll('#portals','#menu')+`

#features{padding:clamp(32px,5vw,72px) max(5%,(100% - 1320px)/2)}
#features>p{max-width:720px;margin-left:0}
#features .links>div{padding:clamp(16px,2vw,30px);background:white;border:1px solid #dae4d4;border-radius:20px}
#features h3{margin:0;font-size:22px}
#features .links p{font-size:16px;margin:8px 0 0}
@media(max-width:850px){#features .links{gap:12px}}
#menu{padding-block:clamp(38px,5vw,86px)}
#menu h2{margin-bottom:10px}
#menu p{margin:0 0 28px;max-width:none}
.menu-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:20px}
article{display:flex;flex-direction:column;text-align:center;background:white;border:1px solid #dae4d4;padding:10px;border-radius:24px}
article img{width:100%;aspect-ratio:1.22;object-fit:contain;background:#f2f7dd;border-radius:13px}
article:nth-child(4n+2) img{background:#ffefcf}
article:nth-child(4n+3) img{background:#fce9e0}
article:nth-child(4n) img{background:#e4f4e9}
article h3{line-height:1.2;margin:18px 0;font-size:clamp(18px,1.55vw,24px)}
.prices{display:flex;justify-content:space-evenly;margin:auto 0 9px;color:#466350;font-size:14px}
.prices span{flex:1}
.prices span+span{border-left:1px solid #dae4d4}
.prices strong{display:block;color:#124632;font-size:18px}
#events{display:grid;grid-template-columns:1fr 1fr;align-items:center;gap:5vw;padding:5% max(6%,(100% - 1320px)/2);background:#eef6d6}
#events img{width:100%;aspect-ratio:1.5;object-fit:cover;border-radius:24px}
#events h2{margin:14px 0}
@media(max-width:970px){.menu-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){nav{justify-content:center;gap:clamp(10px,4vw,28px)}#events{grid-template-columns:1fr;text-align:center;padding-block:36px}}
@media(max-width:700px){
.menu-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
#menu{padding-inline:4%}
article{padding:6px;border-radius:18px}
article img{aspect-ratio:1;border-radius:11px}
article h3{font-size:16px;margin:12px 0}
.prices{font-size:12px}.prices strong{font-size:16px}
footer{flex-direction:column}
}
`);
