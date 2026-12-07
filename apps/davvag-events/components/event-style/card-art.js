(function(){
    'use strict';
    var tags=['g','text','rect','circle','ellipse','path','line','polyline','polygon','image','defs','linearGradient','radialGradient','stop','use'];
    var numeric=['x','y','width','height','cx','cy','r','rx','ry','x1','y1','x2','y2','fx','fy','stroke-width','stroke-dashoffset','font-size','letter-spacing'];
    var enums={'text-anchor':['start','middle','end'],'font-style':['normal','italic'],'font-weight':['normal','bold','100','200','300','400','500','600','700','800','900'],'stroke-linecap':['butt','round','square'],'stroke-linejoin':['miter','round','bevel'],gradientUnits:['objectBoundingBox','userSpaceOnUse'],spreadMethod:['pad','reflect','repeat'],preserveAspectRatio:['none','xMidYMid meet','xMidYMid slice'],'fill-rule':['nonzero','evenodd']};
    var fields=['title','hosts','sender','recipient','heading','message','venue','address','start','end','rsvpDeadline','timezone'];
    function copy(o){return JSON.parse(JSON.stringify(o));}
    function id(){return 'l-'+Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)),function(n){return ('0'+n.toString(16)).slice(-2);}).join('');}
    function number(v,min,max){var n=Number(v);if(!isFinite(n)||n<(min==null?-100000:min)||n>(max==null?100000:max))throw Error('Enter a valid canvas measurement.');return Math.round(n*10000)/10000;}
    function esc(v){return String(v==null?'':v).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
    function literal(v){return esc(v).replace(/[{}\[\]]/g,function(c){return {'{':'&#123;','}':'&#125;','[':'&#91;',']':'&#93;'}[c];});}
    function motion(){return {x:0,y:0,rotation:0,sx:1,sy:1,ox:0,oy:0};}
    function node(tag,props,text,label){return {id:id(),tag:tag,label:label||tag,props:props||{},text:text||'',binding:'',leading:1.3,locked:false,hidden:false,motion:motion(),children:[]};}
    function props(input,tag){
        var out={};Object.keys(input||{}).forEach(function(k){var v=input[k];
            if(numeric.indexOf(k)>=0){if(typeof v==='string'&&/^-?\d+(?:\.\d+)?%$/.test(v)){out[k]=number(v.slice(0,-1),-1000,1000)+'%';return;}out[k]=number(v,['width','height','r','rx','ry','stroke-width','font-size'].indexOf(k)>=0?0:null);return;}
            if(['fill','stroke','stop-color'].indexOf(k)>=0){if(!/^(#[a-f0-9]{6}|none|inherit|currentColor|url\(#art-[A-Za-z0-9_-]+\))$/i.test(v))throw Error('Choose a solid colour or a local gradient.');out[k]=v;return;}
            if(['opacity','fill-opacity','stroke-opacity','stop-opacity'].indexOf(k)>=0){out[k]=number(v,0,1);return;}
            if(k==='id'){if(!/^art-[A-Za-z0-9_-]{1,100}$/.test(v))throw Error('Invalid artwork identifier.');out[k]=v;return;}
            if(k==='href'){if(tag==='image'&&/^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(v)&&v.length<=100000){out[k]=v;return;}if(tag==='use'&&/^#art-[A-Za-z0-9_-]{1,100}$/.test(v)){out[k]=v;return;}throw Error('Only embedded images and local artwork references are supported.');}
            if(k==='d'){if(typeof v!=='string'||v.length>24000||!/^[MmZzLlHhVvCcSsQqTtAaEe0-9.,+\s-]*$/.test(v))throw Error('Use valid vector path data.');out[k]=v;return;}
            if(k==='points'||k==='stroke-dasharray'){if(typeof v!=='string'||v.length>12000||!/^(none|[0-9eE.,+\s-]+)$/.test(v))throw Error('Use valid vector measurements.');out[k]=v;return;}
            if(k==='transform'){if(typeof v!=='string'||v.length>2000||!/^(\s*(matrix|translate|scale|rotate|skewX|skewY)\([0-9eE.,+\s-]+\)\s*)*$/.test(v))throw Error('Use valid artwork transforms.');out[k]=v;return;}
            if(k==='font-family'){if(typeof v!=='string'||v.length>150||!/^[A-Za-z0-9\s,'"_-]+$/.test(v))throw Error('Choose a valid typeface.');out[k]=v;return;}
            if(enums[k]){if(enums[k].indexOf(String(v))<0)throw Error('Unsupported artwork style.');out[k]=String(v);return;}
            if(k==='offset'){out[k]=typeof v==='string'&&/%$/.test(v)?number(v.slice(0,-1),0,100)+'%':number(v,0,1);return;}
            throw Error('Unsupported vector property: '+k);
        });return out;
    }
    function textBox(value){
        if(!value||typeof value!=='object'||Array.isArray(value))throw Error('Use valid text box settings.');
        Object.keys(value).forEach(function(key){if(['width','height','wrap','overflow','verticalAlign'].indexOf(key)<0)throw Error('Unsupported text box setting.');});
        if(value.wrap!=null&&typeof value.wrap!=='boolean')throw Error('Choose whether text wraps.');
        var b={width:number(value.width==null?800:value.width,1,10000),height:number(value.height==null?240:value.height,1,10000),wrap:value.wrap==null?true:value.wrap,overflow:value.overflow||'hidden',verticalAlign:value.verticalAlign||'top'};
        if(['hidden','visible'].indexOf(b.overflow)<0||['top','middle','bottom'].indexOf(b.verticalAlign)<0)throw Error('Choose valid text box alignment and overflow.');return b;
    }
    function normalise(b){
        if(!b||b.version!==2||!Array.isArray(b.nodes))throw Error('Use a valid free-canvas document.');
        var c=b.canvas||{},out={version:2,kind:b.kind||'greeting',canvas:{width:number(c.width,200,4000),height:number(c.height,200,4000),background:c.background,title:String(c.title||'Greeting card').slice(0,180),description:String(c.description||'').slice(0,2000)},nodes:[]},count=0,ids={},svgIds={},imageBytes=0;
        if(['invitation','greeting','blank'].indexOf(out.kind)<0||!/^#[a-f0-9]{6}$/i.test(c.background))throw Error('Choose a valid canvas background.');
        function walk(rows,depth){if(!Array.isArray(rows)||depth>16)throw Error('Artwork is nested too deeply.');return rows.map(function(n){
            if(++count>500||!/^l-[a-f0-9-]+$/.test(n.id)||ids[n.id]||tags.indexOf(n.tag)<0)throw Error('Use up to 500 uniquely named vector layers.');ids[n.id]=true;
            var p=props(n.props,n.tag);if(p.id){if(svgIds[p.id])throw Error('Artwork identifiers must be unique.');svgIds[p.id]=true;}
            if(n.tag==='image')imageBytes+=(p.href||'').length;if(imageBytes>350000)throw Error('Reduce image sizes to keep this card small enough to save.');
            var m=n.motion||{},o=node(n.tag,p,String(n.text||'').slice(0,4000),String(n.label||n.tag).slice(0,80));o.id=n.id;o.binding=n.binding||'';
            if(o.binding&&fields.indexOf(o.binding)<0)throw Error('Choose a supported event field.');o.leading=number(n.leading==null?1.3:n.leading,0.5,3);o.locked=!!n.locked;o.hidden=!!n.hidden;
            o.motion={x:number(m.x||0,-10000,10000),y:number(m.y||0,-10000,10000),rotation:number(m.rotation||0,-3600,3600),sx:number(m.sx==null?1:m.sx,0.02,50),sy:number(m.sy==null?1:m.sy,0.02,50),ox:number(m.ox||0,-10000,10000),oy:number(m.oy||0,-10000,10000)};o.children=walk(n.children||[],depth+1);if(n.textBox!=null){if(n.tag!=='text')throw Error('Text boxes belong to text layers.');o.textBox=textBox(n.textBox);}return o;
        });}
        out.nodes=walk(b.nodes,0);var all={},expanded=0;flatten(out.nodes,true).forEach(function(r){if(r.node.props.id)all[r.node.props.id]=r.node;});
        function refs(rows,trail,depth){if(depth>32)throw Error('Artwork references are nested too deeply.');rows.forEach(function(n){if(++expanded>5000)throw Error('Artwork repeats too many referenced layers.');['fill','stroke'].forEach(function(k){var m=/^url\(#([^)]+)\)$/.exec(n.props[k]||'');if(m&&(!all[m[1]]||['linearGradient','radialGradient'].indexOf(all[m[1]].tag)<0))throw Error('A gradient reference is missing.');});if(n.tag==='use'){var ref=(n.props.href||'').slice(1);if(!all[ref]||trail.indexOf(ref)>=0)throw Error('Artwork references must exist and cannot form a loop.');refs([all[ref]],trail.concat(ref),depth+1);}refs(n.children,trail,depth+1);});}
        refs(out.nodes,[],0);if(JSON.stringify(out).length>350000)throw Error('This canvas is too large. Simplify paths or reduce images.');return out;
    }
    function transform(m){return 'translate('+m.x+' '+m.y+') translate('+m.ox+' '+m.oy+') rotate('+m.rotation+') scale('+m.sx+' '+m.sy+') translate('+(-m.ox)+' '+(-m.oy)+')';}
    function flatten(nodes,definitions,depth,parent,list){list=list||[];depth=depth||0;(nodes||[]).forEach(function(n){var def=['defs','linearGradient','radialGradient','stop'].indexOf(n.tag)>=0;if(def&&!definitions)return;list.push({node:n,depth:depth,parent:parent||null,siblings:nodes});flatten(n.children,definitions,depth+1,n,list);});return list;}
    function coordinate(value,length){return typeof value==='string'&&/%$/.test(value)?parseFloat(value)*length/100:Number(value);}
    function renderTextBox(n,style,canvas,fields,editing){
        var p=n.props,b=n.textBox,anchor=style['text-anchor']||'start',size=coordinate(style['font-size']==null?40:style['font-size'],40),x=coordinate(p.x||0,canvas.width)-(anchor==='middle'?b.width/2:anchor==='end'?b.width:0),y=coordinate(p.y||0,canvas.height)-size;
        var html='<foreignObject x="'+x+'" y="'+y+'" width="'+b.width+'" height="'+b.height+'" overflow="'+b.overflow+'" data-art-textbox="1" data-art-x="'+esc(p.x||0)+'" data-art-y="'+esc(p.y||0)+'" data-art-anchor="'+anchor+'" data-art-wrap="'+(b.wrap?'1':'0')+'" data-art-overflow="'+b.overflow+'" data-art-valign="'+b.verticalAlign+'" data-art-leading="'+n.leading+'" data-art-binding="'+n.binding+'"';
        Object.keys(p).forEach(function(key){if(['x','y','width','height','text-anchor'].indexOf(key)<0)html+=' '+key+'="'+esc(p[key])+'"';});
        var justify={top:'flex-start',middle:'center',bottom:'flex-end'}[b.verticalAlign],align={start:'left',middle:'center',end:'right'}[anchor],fill=style.fill||'currentColor',color=fill==='none'?'transparent':/^#[a-f0-9]{6}$/i.test(fill)?fill:'inherit';
        var frame='width:100%;height:100%;box-sizing:border-box;display:flex;flex-direction:column;justify-content:'+justify+';overflow:'+b.overflow+';';
        var textStyle='width:100%;box-sizing:border-box;flex-shrink:0;margin:0;color:'+color+';font-family:'+(style['font-family']||'inherit')+';font-size:'+size+'px;font-weight:'+(style['font-weight']||'normal')+';font-style:'+(style['font-style']||'normal')+';letter-spacing:'+(style['letter-spacing']||0)+'px;line-height:'+n.leading+';text-align:'+align+';white-space:'+(b.wrap?'pre-wrap':'pre')+';overflow-wrap:'+(b.wrap?'anywhere':'normal')+';word-break:normal;';
        var resolved=n.binding&&(editing||Object.prototype.hasOwnProperty.call(fields,n.binding)),text=n.binding?(resolved?literal(String(fields[n.binding]||'')):'{{'+n.binding+'}}'):literal(n.text);
        return html+'><div xmlns="http://www.w3.org/1999/xhtml" style="'+esc(frame)+'"><div style="'+esc(textStyle)+'">'+text+'</div></div></foreignObject>';
    }
    function renderNodes(nodes,editing,fields,inDefs,inherited,canvas){var html='';nodes.forEach(function(n){var def=inDefs||['defs','linearGradient','radialGradient','stop'].indexOf(n.tag)>=0,style=Object.assign({},inherited||{},n.props);
        if(!def)html+='<g transform="'+transform(n.motion)+'"'+(n.hidden?' display="none"':'')+(editing?' data-art-id="'+n.id+'"':'')+'>';else if(n.hidden)return;
        if(n.tag==='text'&&n.textBox){html+=renderTextBox(n,style,canvas,fields,editing)+renderNodes(n.children,editing,fields,def,style,canvas);if(!def)html+='</g>';return;}
        html+='<'+n.tag;Object.keys(n.props).forEach(function(k){html+=' '+k+'="'+esc(n.props[k])+'"';});html+='>';
        if(n.tag==='text'){var resolved=n.binding&&(editing||Object.prototype.hasOwnProperty.call(fields,n.binding)),text=n.binding?(resolved?String(fields[n.binding]||''):'{{'+n.binding+'}}'):n.text,lines=text.split('\n');if(lines.length===1)html+=n.binding&&!resolved?text:literal(text);else lines.forEach(function(line,i){html+='<tspan x="'+esc(n.props.x||0)+'" dy="'+(i?number(Number(n.props['font-size']||40)*n.leading,0):0)+'">'+literal(line)+'</tspan>';});}
        html+=renderNodes(n.children,editing,fields,def,style,canvas)+'</'+n.tag+'>';if(!def)html+='</g>';
    });return html;}
    function render(b,editing,fields){b=normalise(b);var c=b.canvas;return '<svg xmlns="http://www.w3.org/2000/svg" width="'+c.width+'" height="'+c.height+'" viewBox="0 0 '+c.width+' '+c.height+'" role="img" aria-label="'+literal(c.title||'Greeting card')+'"><title>'+literal(c.title||'Greeting card')+'</title><desc>'+literal(c.description||'')+'</desc><rect width="'+c.width+'" height="'+c.height+'" fill="'+c.background+'"></rect>'+renderNodes(b.nodes,!!editing,fields||{},false,{},c)+'</svg>';}
    function compile(b,codes,fields){return {html:'<article class="art-card">'+render(b,false,fields)+'</article>'+(codes||[]).filter(function(c){return ['participation','greeting','media'].indexOf(c)>=0;}).map(function(c){return '['+c+']';}).join(''),css:'.art-card{margin:0 auto;background:var(--background);max-width:1200px}.art-card svg{display:block;width:100%;height:auto;font-family:var(--font)}'};}
    function blank(width,height,background){return {version:2,kind:'greeting',canvas:{width:width||1200,height:height||1500,background:background||'#fcf7ee',title:'Greeting card',description:''},nodes:[]};}
    function create(type,c,color){var x=c.width/2,y=c.height/2,p,n;color=color||'#743d60';
        if(type==='text'||type==='heading'){n=node('text',{x:x,y:y,'font-size':type==='heading'?80:42,'font-family':'inherit','text-anchor':'middle',fill:color},type==='heading'?'Your beautiful heading':'Write something meaningful',type==='heading'?'Heading':'Text');n.textBox=textBox({width:Math.min(type==='heading'?c.width-80:800,c.width-80),height:Math.min(240,c.height-40)});return n;}
        if(type==='rect')p={x:x-180,y:y-100,width:360,height:200,rx:12,fill:color,stroke:'none','stroke-width':2};
        if(type==='ellipse')p={cx:x,cy:y,rx:160,ry:100,fill:color,stroke:'none','stroke-width':2};
        if(type==='line')p={x1:x-180,y1:y,x2:x+180,y2:y,fill:'none',stroke:color,'stroke-width':4,'stroke-linecap':'round'};
        if(type==='star'||type==='heart'){p={d:type==='star'?'M50 0L61 35L98 35L68 57L79 92L50 71L21 92L32 57L2 35L39 35Z':'M50 90C-20 45 0-10 32 8C42 13 47 21 50 28C53 21 58 13 68 8C100-10 120 45 50 90Z',fill:color,stroke:'none','stroke-width':2};n=node('path',p,'',type);n.motion.x=x-100;n.motion.y=y-100;n.motion.sx=n.motion.sy=2;return n;}
        if(type==='frame'){n=node('g',{},'','Double border');n.children=[node('rect',{x:38,y:38,width:c.width-76,height:c.height-76,rx:3,fill:'none',stroke:color,'stroke-width':2},'','Outer border'),node('rect',{x:50,y:50,width:c.width-100,height:c.height-100,rx:2,fill:'none',stroke:color,'stroke-width':1,opacity:0.45},'','Inner border')];return n;}
        if(type==='image')return node('image',{x:x-240,y:y-180,width:480,height:360,href:'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jN1sAAAAASUVORK5CYII=',preserveAspectRatio:'xMidYMid meet'},'','Image');
        return node(type,p||{},'',type);
    }
    function colour(v){v=String(v).trim();var named={black:'#000000',white:'#ffffff',transparent:'none',red:'#ff0000',blue:'#0000ff',green:'#008000',gold:'#ffd700',ivory:'#fffff0'};if(named[v.toLowerCase()])return named[v.toLowerCase()];if(/^#[a-f0-9]{3}$/i.test(v))return '#'+v.slice(1).split('').map(function(c){return c+c;}).join('');return v;}
    function parse(source,css){
        if(typeof source!=='string'||source.length>250000||(css||'').length>100000)throw Error('Choose a smaller SVG card.');
        if(/<!ENTITY|<!DOCTYPE[^>]+\[/i.test(source))throw Error('XML entities are not supported.');
        var doc=new DOMParser().parseFromString(source,/<html\b/i.test(source)?'text/html':'image/svg+xml'),svg=doc.querySelector('svg');if(!svg||doc.querySelector('parsererror'))throw Error('Choose an SVG file or an HTML card containing SVG artwork.');
        Array.prototype.forEach.call(svg.attributes,function(a){if(/^on/i.test(a.localName))throw Error('SVG event handlers cannot be imported.');});
        css=(css||'')+'\n'+Array.prototype.map.call(doc.querySelectorAll('style'),function(s){return s.textContent;}).join('\n');
        if(/@import|expression\s*\(|javascript\s*:/i.test(css)||/url\s*\(/i.test(css.replace(/url\(\s*(['"]?)#[A-Za-z0-9_-]+\1\s*\)/g,'')))throw Error('Import self-contained artwork without external styles or image URLs.');
        var rules=[],clean=css.replace(/\/\*[\s\S]*?\*\//g,''),re=/([^{}]+)\{([^{}]*)\}/g,m;
        function declarations(text){var o={};text.split(';').forEach(function(d){var i=d.indexOf(':');if(i<0)return;var key=d.slice(0,i).trim(),value=d.slice(i+1).replace(/!important\s*$/,'').trim();if(['fill','stroke','stop-color'].indexOf(key)>=0)value=colour(value);if(numeric.indexOf(key)>=0)value=value.replace(/px$/,'');if(['fill','stroke','stop-color'].indexOf(key)>=0||['opacity','fill-opacity','stroke-opacity','stop-opacity','font-family','font-size','font-weight','font-style','text-anchor','stroke-width','stroke-linecap','stroke-linejoin','stroke-dasharray','letter-spacing','fill-rule'].indexOf(key)>=0)o[key]=value;});return o;}
        while((m=re.exec(clean)))if(m[1].trim()[0]!=='@')rules.push({selector:m[1].trim(),values:declarations(m[2])});
        var ids={},prefix='art-'+id().slice(2,10)+'-';Array.prototype.forEach.call(svg.querySelectorAll('[id]'),function(el){ids[el.getAttribute('id')]=prefix+el.getAttribute('id').replace(/[^A-Za-z0-9_-]/g,'-');});
        function walk(el){var tag=el.localName;
            if(tag==='foreignObject'&&el.getAttribute('data-art-textbox')==='1'){
                var divs=el.querySelectorAll('*');if(divs.length!==2||Array.prototype.some.call(divs,function(child){return child.localName!=='div'||Array.prototype.some.call(child.attributes,function(a){return ['style','xmlns'].indexOf(a.localName)<0||/url\s*\(|javascript\s*:|expression\s*\(/i.test(a.value);});}))throw Error('Import a plain text box without active HTML.');
                var textElement=doc.createElementNS('http://www.w3.org/2000/svg','text');Array.prototype.forEach.call(el.attributes,function(a){if(/^data-art-/.test(a.localName)||['x','y','width','height','overflow'].indexOf(a.localName)>=0)return;textElement.setAttribute(a.localName,a.value);});
                textElement.setAttribute('x',el.getAttribute('data-art-x')||el.getAttribute('x')||'0');textElement.setAttribute('y',el.getAttribute('data-art-y')||el.getAttribute('y')||'0');textElement.setAttribute('text-anchor',el.getAttribute('data-art-anchor')||'start');textElement.textContent=el.textContent;
                var boxed=walk(textElement);boxed.binding=el.getAttribute('data-art-binding')||'';boxed.leading=number(el.getAttribute('data-art-leading')||1.3,0.5,3);boxed.textBox=textBox({width:Number(el.getAttribute('width')),height:Number(el.getAttribute('height')),wrap:el.getAttribute('data-art-wrap')!=='0',overflow:el.getAttribute('data-art-overflow')||'hidden',verticalAlign:el.getAttribute('data-art-valign')||'top'});return boxed;
            }
if(['title','desc','style'].indexOf(tag)>=0)return null;if(tags.indexOf(tag)<0)throw Error('Unsupported SVG element: '+tag+'. Use basic vector artwork without scripts, filters or embedded HTML.');var p={};
            Array.prototype.forEach.call(el.attributes,function(a){var k=a.localName;if(/^on/i.test(k))throw Error('SVG event handlers cannot be imported.');if(['class','style','xmlns','role','version','aria-label','aria-labelledby','aria-describedby'].indexOf(k)>=0)return;if(k==='href')p.href=a.value;else p[k]=a.value;});
            rules.forEach(function(r){try{if(el.matches(r.selector))Object.assign(p,r.values);}catch(e){}});Object.assign(p,declarations(el.getAttribute('style')||''));
            Object.keys(p).forEach(function(k){if(k==='id')p[k]=ids[p[k]];if(k==='href'&&p[k][0]==='#')p[k]='#'+(ids[p[k].slice(1)]||'missing');if(['fill','stroke','stop-color'].indexOf(k)>=0){p[k]=colour(p[k]).replace(/^url\(['"]?#([^)'"\s]+)['"]?\)$/,'url(#'+(ids[(p[k].match(/#([^)'"\s]+)/)||[])[1]]||'missing')+')');}});
            var n=node(tag,props(p,tag),tag==='text'?el.textContent:'',tag==='text'?(el.textContent.slice(0,42)||'Text'):(el.getAttribute('id')||tag));
            if(tag!=='text')n.children=Array.prototype.map.call(el.children,walk).filter(Boolean);return n;
        }
        var view=(svg.getAttribute('viewBox')||'').trim().split(/[ ,]+/).map(Number),width=view.length===4?view[2]:parseFloat(svg.getAttribute('width')),height=view.length===4?view[3]:parseFloat(svg.getAttribute('height'));
        width=width||1200;height=height||1500;var factor=Math.min(1,4000/Math.max(width,height));factor=Math.max(factor,200/Math.min(width,height));var b=blank(Math.round(width*factor),Math.round(height*factor));b.nodes=Array.prototype.map.call(svg.children,walk).filter(Boolean);b.canvas.title=(svg.querySelector('title')||{}).textContent||'Greeting card';b.canvas.description=(svg.querySelector('desc')||{}).textContent||'';var first=b.nodes[0];if(first&&first.tag==='rect'&&!Number(first.props.x||0)&&!Number(first.props.y||0)&&Number(first.props.width)===width&&Number(first.props.height)===height&&/^#[a-f0-9]{6}$/i.test(first.props.fill||'')&&!first.props.stroke){b.canvas.background=first.props.fill;b.nodes.shift();}
        if(view.length===4&&(view[0]||view[1])){var g=node('g',{transform:'translate('+(-view[0])+' '+(-view[1])+')'},'','Imported artwork');g.children=b.nodes;b.nodes=[g];}
        var rootProps={};Array.prototype.forEach.call(svg.attributes,function(a){if(['fill','stroke','stroke-width','opacity','fill-opacity','stroke-opacity','font-family','font-size','font-style','font-weight','text-anchor','letter-spacing'].indexOf(a.localName)>=0)rootProps[a.localName]=a.value;});rules.forEach(function(r){try{if(svg.matches(r.selector))Object.assign(rootProps,r.values);}catch(e){}});Object.assign(rootProps,declarations(svg.getAttribute('style')||''));Object.keys(rootProps).forEach(function(k){if(['fill','stroke','stop-color'].indexOf(k)>=0)rootProps[k]=colour(rootProps[k]).replace(/url\(['"]?#([^)'"\s]+)['"]?\)/g,function(_,ref){return 'url(#'+(ids[ref]||'missing')+')';});});if(Object.keys(rootProps).length){var rootGroup=node('g',props(rootProps,'g'),'','Artwork');rootGroup.children=b.nodes;b.nodes=[rootGroup];}
        if(factor!==1){var scaleGroup=node('g',{transform:'scale('+factor+')'},'','Imported artwork');scaleGroup.children=b.nodes;b.nodes=[scaleGroup];}return normalise(b);
    }
    function duplicate(b,n){var out=copy(n),mapping={};flatten([out],true).forEach(function(r){r.node.id=id();if(r.node.props.id){mapping[r.node.props.id]='art-'+id().slice(2);r.node.props.id=mapping[r.node.props.id];}});flatten([out],true).forEach(function(r){['fill','stroke'].forEach(function(k){var m=/^url\(#([^)]+)\)$/.exec(r.node.props[k]||'');if(m&&mapping[m[1]])r.node.props[k]='url(#'+mapping[m[1]]+')';});if(r.node.props.href&&mapping[r.node.props.href.slice(1)])r.node.props.href='#'+mapping[r.node.props.href.slice(1)];});out.motion.x+=20;out.motion.y+=20;return out;}
    window.DavvagCardArt={textBox:textBox,node:node,id:id,motion:motion,transform:transform,normalise:normalise,render:render,compile:compile,blank:blank,create:create,parse:parse,flatten:flatten,duplicate:duplicate,copy:copy};
})();
