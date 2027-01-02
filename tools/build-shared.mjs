import {mkdirSync,cpSync,readFileSync,writeFileSync,readdirSync,mkdtempSync} from 'node:fs';
import {relative,dirname,join} from 'node:path';
import {tmpdir} from 'node:os';
import {execFileSync} from 'node:child_process';
const root=mkdtempSync(join(tmpdir(),'jc-shared-'));
const web=join(root,'public_html');
mkdirSync(web);
for(const f of ['public','api','assets','db.php','db-credentials.php','get_location.php','track_order.php','update_location.php','rider_delivery.php','api-config.js']){
 cpSync(f,join(web,f),{recursive:true,filter:path=>!path.endsWith('.htaccess')});
}
const read=f=>readFileSync(f,'utf8');
const write=writeFileSync;
write(join(web,'db-local.php'),"<?php return require dirname(__DIR__) . '/private.php';");
for(const f of readdirSync(web,{recursive:true}).filter(f=>f.endsWith('.php'))){
 const path=join(web,f);
 const gate=relative(dirname(path),join(root,'gate.php')).replaceAll('\\','/');
 let code=read(path);
 if(f.replaceAll('\\','/')==='api/api/products/create.php'){
  code=code.replace('(name, description, image,','(product_name, image_url, name, description, image,').replace('(:name, :description,', '(:canonical, :picture, :name, :description,').replace("if ($stmt->execute())", "$stmt->bindParam(':canonical', $name);\n$stmt->bindParam(':picture', $image);\nif ($stmt->execute())");
 }
 if(f.replaceAll('\\','/')==='api/api/products/update.php'){
  code=code.replace('name = :name','product_name = :canonical, name = :name').replace("$params[':name'] =", "$params[':canonical'] = $params[':name'] =").replace('image = :image','image_url = :picture, image = :image').replace("$params[':image'] =", "$params[':picture'] = $params[':image'] =");
 }
 write(path,"<?php require_once __DIR__ . '/"+gate+"'; ?>"+code);
}
// Reuse the static storefront for visitors. Only the interactive demo needs a code.
execFileSync(process.execPath,['tools/build-vercel.mjs','--portfolio']);
const portfolio=read('dist/index.html')
  .replace('/assets/css/home.css','/assets/css/portfolio.css')
  .replace('href="#branches">Our branches','href="/public/index.php">Open demo');
if(!portfolio.includes('Open demo') || portfolio.includes('<?')) throw Error('Invalid portfolio');
write(join(web,'index.php'),portfolio);
cpSync('dist/assets/css/home.css',join(web,'assets/css/portfolio.css'));
cpSync('SERV00-GUIDE.md',join(root,'START-HERE.txt'));
const guard=read('docker/php/demo.php').replace("$_SERVER['HTTP_HOST'] = getenv('PUBLIC_HOST');","ini_set('display_errors','0'); $GLOBALS['jc_settings'] = require __DIR__ . '/private.php';").replace("getenv('DEMO_CODE')","$GLOBALS['jc_settings']['demo_code']");
write(join(root,'gate.php'),guard);
write(join(root,'private.php'),`<?php
return [
 'host'=>'REPLACE_MYSQL_HOST', 'port'=>3306,
 'name'=>'REPLACE_DATABASE', 'user'=>'REPLACE_DB_USER',
 'password'=>'REPLACE_DB_PASSWORD',
 'demo_code'=>'',
 'PUBLIC_URL'=>'https://YOUR-DOMAIN',
 'GOOGLE_CLIENT_ID'=>'',
 'GOOGLE_CLIENT_SECRET'=>'',
 'PAYMONGO_SECRET_KEY'=>'',
 'PAYMONGO_WEBHOOK_SECRET'=>'',
 'PAYMONGO_METHODS'=>'card,gcash'
];
`);
const schema=read('database/schema.sql').replace(/^(CREATE DATABASE|USE |DROP TABLE|-- Full DDL).*$/gm,'').replace(/DELIMITER \$\$[\s\S]*?DELIMITER ;/,'');
write(join(root,'import.sql'),schema);
console.log(root);
