// Rebuild with node scripts/generate-docs.mjs. All photography and the
// official wordmark are from https://www.xchm.in/ (December 2026).
import fs from 'node:fs';
import path from 'node:path';
import { execFileSync } from 'node:child_process';
import { pathToFileURL } from 'node:url';

const root = path.resolve(import.meta.dirname, '..');
const out = path.join(root, 'public/docs');
const tmp = path.join(root, 'storage/app/docs-build');
fs.mkdirSync(tmp, {recursive:true});
const fees = JSON.parse(fs.readFileSync(path.join(root,'resources/admissions/fees.json'),'utf8'));
const money = amount => '₹'+amount.toLocaleString('en-IN');
const fee = code => money(fees.programmes.find(p=>p.code===code).amount);
const site = 'https://www.xchm.in';
const chat = msg => 'https://wa.me/918093000129?text='+encodeURIComponent(msg);
const visit = chat('Hi! I would like to visit Xavier College of Hotel Management with my family. Could you confirm the campus address and available dates?');
const photo = (key,height,position='50% 50%') => '<img style="height:'+height+'px;object-position:'+position+'" src="data:image/'+(key==='Xavier'?'png':'jpeg')+';base64,'+fs.readFileSync(path.join(root,'resources/admissions',key+(key==='Xavier'?'.png':'.jpg'))).toString('base64')+'">';
const css = `
@page {size:540px 810px; margin:0}
*{box-sizing:border-box;margin:0;padding:0}
:root{--ink:#063f35;--paper:#fcf7eb;--gold:#ffd467;--rust:#ba4126}
body{font:20px/1.38 "Segoe UI",sans-serif;color:var(--ink);-webkit-print-color-adjust:exact}
section{width:540px;height:810px;position:relative;background:var(--paper);break-after:page;display:flow-root}
section:last-child{break-after:auto}
.dark{background:var(--ink);color:var(--paper)}
img{display:block;object-fit:cover;width:100%}
a{color:inherit;text-decoration:none}
header,footer,.row,.logo{display:flex;align-items:center;justify-content:space-between}
header,footer,.label,.tag{font:700 13px/1.2 "Segoe UI";text-transform:uppercase;letter-spacing:1.7px}
header{height:60px;padding:0 32px}
footer{position:absolute;left:32px;right:32px;bottom:0;border-top:1px solid;height:46px;font-size:12px}
h1,h2,h3,.num{font:normal 55px/.99 Georgia;letter-spacing:-2px}
h1{font-size:66px;letter-spacing:-3px}
h3{font-size:29px;line-height:1.12;letter-spacing:-.65px}
em,.num,.label{color:var(--rust)}
.dark em,.dark .num,.dark .label{color:var(--gold)}
.pad{padding:19px 32px 0}
p{margin:14px 0 0}
.logo{padding:0 30px;height:96px;background:white;color:var(--ink)}
.logo img{width:174px;object-fit:contain}
.logo .label{text-align:right;line-height:1.65;color:var(--ink)}
.cta{display:flex;align-items:center;justify-content:space-between;padding:15px 21px;margin-top:18px;background:var(--ink);color:white;font-weight:650;font-size:19px;border-radius:2px}
.dark .cta{background:var(--gold);color:var(--ink)}
.cta b{font:23px/1 "Segoe UI Symbol"}
.item{display:grid;grid-template-columns:55px auto;gap:10px;border-top:1px solid #82978b;padding:12px 0}
.item p{margin:5px 0 0;font-size:18px}
.num{font-size:33px;font-style:italic}
.duo{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.duo img{min-width:0}
.tag{background:var(--gold);color:var(--ink);display:inline-block;padding:10px 14px}
.stamp{position:absolute;right:29px;width:116px;height:116px;transform:rotate(9deg);border-radius:50%;background:var(--gold);color:var(--ink);text-align:center;padding-top:23px;border:5px double var(--ink);font:bold 13px/1.2 "Segoe UI";letter-spacing:1px}
.stamp b{display:block;font:italic 30px/1.1 Georgia;letter-spacing:-1px}
aside{border-left:4px solid var(--rust);padding-left:16px;margin-top:18px;font-size:18px}
.dark aside{border-color:var(--gold)}
table{width:100%;border-collapse:collapse;font-size:17px;line-height:1.32;margin-top:17px}
th,td{text-align:left;padding:9px 8px;vertical-align:top;border-bottom:1px solid #9eafa4}
th{background:var(--ink);color:white}
td:first-child{font-weight:650;width:25%}td:not(:first-child){width:37.5%}
@media screen{body{background:#d3dcd7}section{margin:15px auto}}
`;
const button = (title,url) => '<a class="cta" href="'+url+'">'+title+'<b>↗</b></a>';
const item = (n,title,copy) => '<div class="item"><div class="num">'+n+'</div><div><h3>'+title+'</h3><p>'+copy+'</p></div></div>';
const logo = name => '<div class="logo">'+photo('Xavier',68)+'<span class="label">'+name+'<br>2026 / 27</span></div>';
let total=6;
const page = (n,title,body,dark=false) => `<section id="p${n}" class="${dark?'dark':''}">${title?'<header><a href="'+site+'">XCHM &nbsp; / &nbsp; Odisha</a><span>'+title+'</span></header>':''}${body}<footer><a href="${site}">www.xchm.in</a><a href="${visit}">WhatsApp ↗</a><span>0${n} &nbsp; / &nbsp; 0${total}</span></footer></section>`;
const brochure = [
page(1,'',`${logo('College brochure')}${photo('g13',321,'50% 40%')}<div class="stamp" style="top:362px">MADE AT<b>Xavier</b>ODISHA</div>
<div class="pad"><div class="label">Hotel management</div>
<h1 style="margin-top:17px">Your first<br><em>hotel shift.</em></h1>
<p>What does it take to run a hotel? Step inside Xavier and see where students begin.</p>
${button('Plan a campus visit',visit)}</div>`,true),
page(2,'Behind the pass',`<div style="padding:8px 32px 25px"><h2>Before a plate<br><em>leaves the kitchen.</em></h2></div>${photo('c5',268,'50% 45%')}
<div class="pad"><div class="label">Food production &nbsp; / &nbsp; Practical training</div>
<p>Four orders arrive together. One guest needs a change. How do you get every dish to the table hot, correct and on time?</p>
<p>In the training kitchen, you practise preparation, timing and the handoff to the service team.</p>
<aside><b>On your visit</b> &nbsp; Ask a student to walk you through the last dish they made.</aside></div>`),
page(3,'The guest experience',`${photo('v6',246,'50% 45%')}<div class="pad"><h2>Try the other side<br><em>of the table.</em></h2>
<p style="margin-bottom:14px">A guest asks what’s in a dish. You need to listen, check with the kitchen and explain it clearly.</p>
${item('01','At the restaurant','Set a table, take an order and coordinate service with your team.')}
${item('02','At the front desk','Welcome a guest, confirm a reservation and handle a change of plans.')}</div>`,true),
page(4,'Student life',`<div style="padding:4px 32px 23px"><h2>Meet your<br><em>future teammates.</em></h2></div>${photo('g3',230)}<div class="duo" style="margin-top:8px">${photo('v3',143)}${photo('g5',143)}</div>
<div class="pad"><div class="label">On campus &nbsp; / &nbsp; Sport &nbsp; / &nbsp; On stage</div>
<p>From a cricket match to a college show, you’ll find plenty of ways to practise teamwork outside class.</p>
<a href="${site}/gallery" style="display:block;margin-top:12px;font-weight:700">Open the XCHM photo gallery ↗</a></div>`),
page(5,'Our Programmes',`<div class="pad" style="padding-top:10px"><div class="label">Four routes into hospitality &nbsp; · &nbsp; 210 seats</div>
<h2 style="margin:8px 0 12px;font-size:42px;line-height:1.02">Where would you <em>like to work?</em></h2>
<style>#p5 .item{padding:9px 0;grid-template-columns:42px auto}#p5 .item h3{font-size:22px;line-height:1.15}#p5 .item p{font-size:14.5px;margin:2px 0 0}#p5 .num{font-size:24px}#p5 .p5-note{margin:0 0 8px;font-size:13.5px;line-height:1.3;color:#355249}#p5 .cta{margin-top:12px;padding:12px 18px;font-size:16px}</style>
${item('01','Bachelor of Hotel Management (BHM)','3 years &nbsp; · &nbsp; 60 seats &nbsp; · &nbsp; +2 with minimum 50%')}
<p class="p5-note">Operations, kitchen, front office &amp; housekeeping. <b>Scholarship:</b> 60% or above → ₹30,000.</p>
${item('02','Master of Hotel Management','2 years &nbsp; · &nbsp; 30 seats &nbsp; · &nbsp; Graduation with minimum 45%')}
<p class="p5-note">Postgraduate leadership in hospitality. <b>Scholarship:</b> 70% or above → ₹30,000.</p>
${item('03','Diploma in Hotel Management','1 year &nbsp; · &nbsp; 60 seats &nbsp; · &nbsp; After 10th or +2')}
<p class="p5-note">Hands-on kitchen, service, reception &amp; housekeeping. <b>Scholarship:</b> 60% → ₹10,000.</p>
${item('04','PG in Hotel Management','1.5 years &nbsp; · &nbsp; 60 seats &nbsp; · &nbsp; Graduation')}
<p class="p5-note">Postgraduate hospitality programme. <b>Scholarship:</b> ₹10,000.</p>
${button('Talk through my options',chat('Hi! Can you help me choose between BHM, Master, Diploma and PG in Hotel Management based on my qualification?'))}</div>`),
page(6,'Your campus visit',`${photo('h2',235)}<div class="pad"><h2>Bring your family.<br><em>Bring questions.</em></h2>
<p>Walk through the training spaces together. Ask to see the kitchen, the front office lab and the hostel.</p>
<p>Before you leave, ask for the latest fee sheet and the internship options for your course.</p>
${button('Ask for a visit on WhatsApp',visit)}
<p style="font-size:18px"><b>Xavier College of Hotel Management</b><br><a href="https://wa.me/918093000129">WhatsApp &nbsp; +91 80930 00129</a><br>Confirm the date and location before travelling.</p></div>`,true)
];
total=6;
const ask = name => chat('Hi! Please share the current '+name+' duration, eligibility, fees and internship details for 2026–27.');
const catalog = [
page(1,'',`${logo('Course catalogue')}${photo('c1',323,'50% 41%')}<div class="pad"><div class="label">4 Programmes &nbsp; / &nbsp; 210 Seats</div>
<h1 style="margin:14px 0 10px">Degree, PG <em>or</em><br>diploma?</h1>
<p>Compare all four hotel management programmes, eligibility, scholarships and fees inside.</p>
${button('Compare the courses','#p2')}</div>`),
page(2,'Course comparison',`<div class="pad"><div class="label">Choosing a route</div><h2 style="margin-top:10px">Four programmes.<br><em>210 seats.</em></h2>
<table style="font-size:14.5px;margin-top:12px"><tr><th>Course</th><th>Duration</th><th>Eligibility</th><th>Seats</th><th>Scholarship</th></tr>
<tr><td>BHM</td><td>3 years</td><td>+2, min 50%</td><td>60</td><td>60%+ → ₹30,000</td></tr>
<tr><td>Master (MHM)</td><td>2 years</td><td>Graduation, min 45%</td><td>30</td><td>70%+ → ₹30,000</td></tr>
<tr><td>Diploma</td><td>1 year</td><td>After 10th or +2</td><td>60</td><td>60% → ₹10,000</td></tr>
<tr><td>PG in HM</td><td>1.5 years</td><td>Graduation</td><td>60</td><td>₹10,000</td></tr></table>
<aside style="font-size:16px"><b>Scholarships &amp; Admission.</b> Course fees are on page 5. The amount due at admission is ${money(fees.admission)} for every programme. Scholarships are confirmed during counselling.</aside>
${button('Check my eligibility',chat('Hi! Can you help me check my eligibility and scholarship across BHM, Master, Diploma and PG in Hotel Management?'))}</div>`),
page(3,'BHM &nbsp; / &nbsp; 3 years',`${photo('g14',201,'50% 40%')}<div class="pad"><div class="label">BHM &nbsp; / &nbsp; Bachelor of Hotel Management</div>
<h2 style="margin:14px 0 20px">How a hotel<br><em>runs.</em></h2>
${item('01','Learn the operations','Follow the guest journey from reservation and check-in to dining and room service.')}
${item('02','Explore the business','Learn how teams manage people, costs and service quality across departments.')}
${button('Ask about the BHM',ask('BHM'))}</div>`,true),
page(4,'Diploma &nbsp; / &nbsp; 1 year',`${photo('c3',201,'50% 40%')}<div class="pad"><div class="label">Diploma in Hotel Management</div>
<h2 style="margin:14px 0 20px">Ready for<br><em>the floor.</em></h2>
${item('01','Prepare for service','Practise food preparation, table setup and the steps of serving a guest.')}
${item('02','Work a guest shift','Learn check-in, billing, linen care and how to prepare a room for the next arrival.')}
${button('Ask about the diploma',ask('Diploma'))}</div>`),
page(5,'Fee guide',`<div class="pad"><div class="label">2026 / 27 &nbsp; • &nbsp; All programmes</div>
<h2 style="margin:15px 0 24px">Course <em>fees.</em></h2>
${fees.programmes.map((p)=>'<div class="row" style="padding:11px 0;border-top:1px solid #82978b"><div><b>'+p.name+'</b><br><span style="font-size:16px">'+p.duration+' · '+p.seats+' seats · '+p.eligibility+'</span></div><h3>'+money(p.amount)+'</h3></div>').join('')}
<div style="background:var(--gold);padding:20px;margin:12px 0"><h3>${money(fees.admission)} at admission</h3><p style="margin-top:7px;font-size:18px">This amount applies to all four programmes.</p></div>
${button('Ask about payment dates',chat('Hi! Please share the payment schedule for my course.'))}</div>`),
page(6,'Admissions checklist',`<div class="pad"><div class="label">2026 / 27 &nbsp; • &nbsp; Family checklist</div>
<h2 style="margin:15px 0 24px">Before you<br><em>enrol.</em></h2>
${item('01','Check your eligibility','Confirm the minimum marks, course duration and application dates for your chosen campus.')}
${item('02','Get the full cost in writing','Ask for tuition, hostel and meals, uniforms, exam charges and any deposits. Check what the fee covers before paying.')}
${item('03','Prepare your documents','Pack Class 10 and 12 marksheets, photos and a transfer certificate. Awaiting results? Ask if an admit card will do.')}
${button('Request the latest fee sheet',chat('Hi! Please share the 2026–27 fee sheet for all four courses, including hostel and meal charges.'))}
<p style="text-align:center;font-size:18px;margin-top:9px"><a href="${visit}">Plan a visit &nbsp; · &nbsp; +91 80930 00129 ↗</a></p></div>`,true)
];
const chrome = [process.env.CHROME_PATH,'C:/Program Files/Google/Chrome/Application/chrome.exe','C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].find(p=>p && fs.existsSync(p));
if(!chrome) throw Error('Set CHROME_PATH to a Chromium browser.');
for(const [slug,title,pages] of [['prospectus','College Brochure',brochure],['course-catalog','Course Catalogue',catalog]]){
 const stem='xchm-'+slug+'-2026-27';
 const html=path.join(tmp,stem+'.html');
 const pdf=path.join(tmp,stem+'.pdf');
 fs.writeFileSync(html,`<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=540"><title>Xavier College of Hotel Management | ${title} 2026–27</title><style>${css}</style><body>${pages.join('')}</body></html>`);
 execFileSync(chrome,['--headless=new','--disable-gpu','--disable-extensions','--no-first-run','--user-data-dir='+path.join(tmp,'profile'),'--no-pdf-header-footer','--print-to-pdf='+pdf,pathToFileURL(html).href],{windowsHide:true,timeout:40000});
 console.log(stem,fs.statSync(pdf).size);
 if(!process.argv.includes('--preview')){
   for(const ext of ['.html','.pdf'])fs.copyFileSync(path.join(tmp,stem+ext),path.join(out,stem+ext));
 }
}


