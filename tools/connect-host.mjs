import {readFileSync, writeFileSync} from 'node:fs';
const file = 'vercel.json';
const config = JSON.parse(readFileSync(file));
const target = process.argv[2];
if (!target) throw Error('Supply an HTTPS PHP origin or --static');
if (target === '--static') {
  delete config.rewrites;
  config.redirects = ['/index.php','/public/index.php'].map(source => ({source,destination:'/',permanent:false}));
} else {
  const url = new URL(target);
  if (url.protocol !== 'https:' || url.href !== url.origin+'/' || url.hostname.endsWith('.vercel.app')) {
    throw Error('Expected a standalone HTTPS PHP origin without a path');
  }
  const res = await fetch(url.origin+'/api/api/products/get-all.php', {redirect:'error',signal:AbortSignal.timeout(15000)});
  if (!res.ok || !(await res.json()).data?.length) throw Error('Menu unavailable. No changes made.');
  config.redirects = ['/','/index.php'].map(source => ({source,destination:'/public/index.php',permanent:false}));
  const routes = ['/public/:path*','/api/api/:path*','/assets/:path*','/api-config.js',
    '/get_location.php','/update_location.php','/track_order.php','/rider_delivery.php'];
  config.rewrites = routes.map(source => ({source,destination:url.origin+source}));
}
writeFileSync(file,JSON.stringify(config,null,2)+'\n');
