/* SVG remains the document model. Paper is used only for explicit geometry edits. */
(function (global) {
    'use strict';
    var NS = 'http://www.w3.org/2000/svg';
    var XLINK = 'http://www.w3.org/1999/xlink';
    var TYPES = ('svg g defs symbol use path rect circle ellipse line polyline polygon text tspan textPath title desc metadata style linearGradient radialGradient stop clipPath mask pattern marker filter feBlend feColorMatrix feComponentTransfer feComposite feConvolveMatrix feDiffuseLighting feDisplacementMap feDistantLight feDropShadow feFlood feFuncA feFuncB feFuncG feFuncR feGaussianBlur feImage feMerge feMergeNode feMorphology feOffset fePointLight feSpecularLighting feSpotLight feTile feTurbulence image animate animateTransform animateMotion mpath set').split(' ');
    var DRAWABLE = 'g use path rect circle ellipse line polyline polygon text image symbol'.split(' ');
    var ID = /^[A-Za-z_][\w.:-]*$/;
    function error(message) { throw new Error(message); }
    function safeValue(value) {
        if (/[\\\x00-\x08\x0b\x0c\x0e-\x1f]|@|(?:https?|javascript|vbscript|file|blob):|expression\s*\(|-moz-binding|behavior\s*:/i.test(value)) error('External resources and active styles are not allowed.');
        var stripped = value.replace(/url\(\s*["']?#[\w.:-]+["']?\s*\)/gi, '');
        if (/url\s*\(|data:/i.test(stripped)) error('Resource URLs must refer to IDs inside this SVG.');
    }
    function parse(source) {
        if (typeof source !== 'string' || new Blob([source]).size > 5242880) error('SVG files are limited to 5 MB.');
        if (/<!DOCTYPE|<!ENTITY|<\?/i.test(source.replace(/^\s*<\?xml[^?]*\?>/i, ''))) error('Document entities and processing instructions are not supported.');
        var doc = new DOMParser().parseFromString(source, 'image/svg+xml'), root = doc.documentElement;
        if (doc.querySelector('parsererror') || root.localName !== 'svg' || root.namespaceURI !== NS) error('Invalid SVG/XML. Include an SVG root with xmlns="' + NS + '".');
        var count = 0;
        function walk(el, depth) {
            if (++count > 10000 || depth > 60) error('SVG exceeds 10,000 elements or 60 nested levels.');
            if (el.namespaceURI !== NS || TYPES.indexOf(el.localName) < 0) error('Unsupported or active element: ' + el.localName);
            Array.from(el.attributes).forEach(function (a) {
                var name = a.localName, value = a.value;
                if (a.namespaceURI === 'http://www.w3.org/2000/xmlns/') return;
                if (/^on/i.test(name) || ['src','srcdoc','tabindex'].indexOf(name.toLowerCase()) >= 0) error('Active attribute is not allowed: ' + name);
                if (name === 'href') {
                    if (/^#[\w.:-]+$/.test(value)) return;
                    if (['image','feImage'].indexOf(el.localName) >= 0 && /^data:image\/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value)) return;
                    error('Only local references and embedded PNG, JPEG or WebP images are allowed.');
                }
                if (name === 'attributeName' && !/^(?:x|y|x1|y1|x2|y2|cx|cy|r|rx|ry|width|height|d|points|fill|stroke|stroke-width|opacity|fill-opacity|stroke-opacity|transform)$/.test(value)) error('Unsupported animation attribute.');
                if (!/^data-|^aria-/i.test(a.name) && ['id','class','font-family'].indexOf(name) < 0) safeValue(value);
            });
            if (el.localName === 'style') safeValue(el.textContent);
            if (el.localName === 'metadata' && el.getAttribute('data-svg-studio') === '1') validateAnimation(el.textContent);
            Array.from(el.children).forEach(function (child) { walk(child, depth + 1); });
        }
        walk(root, 0);
        validateReferences(root, true);
        return root;
    }
    function validateAnimation(json) {
        var m;try{m=JSON.parse(json);}catch(e){error('Invalid animation metadata JSON.');}
        if(!m||m.version!==1||!Number.isFinite(Number(m.duration))||m.duration<.1||m.duration>120||!m.tracks||typeof m.tracks!=='object'||Array.isArray(m.tracks)||Object.keys(m.tracks).length>1000)error('Invalid animation metadata.');
        var count=0;Object.keys(m.tracks).forEach(function(id){if(!ID.test(id)||['__proto__','constructor','prototype'].indexOf(id)>=0||!Array.isArray(m.tracks[id]))error('Invalid animation track.');m.tracks[id].forEach(function(f){if(++count>10000||!f||!Number.isFinite(Number(f.time))||f.time<0||f.time>m.duration||!f.values||typeof f.values!=='object'||['linear','ease-in','ease-out','ease-in-out'].indexOf(f.easing||'linear')<0)error('Invalid keyframe.');Object.keys(f.values).forEach(function(k){var v=f.values[k];if(['x','y','rotation','scaleX','scaleY','opacity'].indexOf(k)>=0){if(!Number.isFinite(Number(v))||Math.abs(v)>1000000||(k==='opacity'&&(v<0||v>1)))error('Invalid numeric keyframe value.');}else if(k==='fill'||k==='stroke'){if(!/^#[0-9a-f]{6}$/i.test(v))error('Animation colors must be six-digit hex colors.');}else if(k==='d'){if(typeof v!=='string'||v.length>200000||/[^MmZzLlHhVvCcSsQqTtAa\d\s.,eE+\-]/.test(v))error('Invalid morph path.');}else error('Unsupported keyframe property.');});});});
    }
    function validateReferences(root, hard) {
        var ids = {}, issues = [], nodes = [root].concat(Array.from(root.querySelectorAll('*')));
        nodes.forEach(function (el) {
            var id = el.getAttribute('id');
            if (id) { if (ids[id]) issues.push('Duplicate ID: ' + id); ids[id] = el; if (!ID.test(id)) issues.push('Invalid ID: ' + id); }
            else if (DRAWABLE.indexOf(el.localName) >= 0 && el !== root) issues.push('Missing ID: ' + (el.getAttribute('data-name') || el.localName));
        });
        var visiting = new Set(), done = new Set(), expansion = 0;
        function refs(el) {
            var out = [];
            Array.from(el.attributes).forEach(function (a) {
                if (a.localName === 'href' && a.value[0] === '#') out.push(a.value.slice(1));
                var re = /url\(\s*["']?#([\w.:-]+)["']?\s*\)/g, m;
                while ((m = re.exec(a.value))) out.push(m[1]);
            });
            return out;
        }
        nodes.forEach(function (el) { refs(el).forEach(function (id) { if (!ids[id]) issues.push('Missing reference: #' + id); }); });
        function visit(el, depth) {
            if (depth > 60 || visiting.has(el)) error('Cyclic or excessively nested SVG reference.');
            if (done.has(el)) return;
            visiting.add(el);
            Array.from(el.children).forEach(function (child) { visit(child, depth + 1); });
            refs(el).forEach(function (id) { if (ids[id]) visit(ids[id], depth + 1); });
            visiting.delete(el); done.add(el);
        }
        // A group referencing a descendant gradient is normal. Only use expansion can recurse.
        function useWalk(el, chain, depth) {
            if (++expansion > 50000 || depth > 60 || chain.has(el)) error('Cyclic or excessive SVG use expansion.');
            var next = new Set(chain); next.add(el);
            Array.from(el.children).forEach(function (child) { useWalk(child, next, depth + 1); });
            if (el.localName === 'use') { var href = el.getAttribute('href') || el.getAttributeNS(XLINK, 'href'); if (href && ids[href.slice(1)]) useWalk(ids[href.slice(1)], next, depth + 1); }
        }
        if (hard) useWalk(root, new Set(), 0);
        return Array.from(new Set(issues));
    }
    function serialize(el) { return new XMLSerializer().serializeToString(el); }
    function num(v, fallback) { if(v===null||v===''||v===undefined)return fallback||0;var n = Number(v); return Number.isFinite(n) ? n : (fallback || 0); }
    function matrix(m) { return 'matrix(' + [m.a,m.b,m.c,m.d,m.e,m.f].map(function (n) { return Math.round(n * 1000000) / 1000000; }).join(' ') + ')'; }
    function make(doc, name, attrs) { var el = doc.createElementNS(NS, name); Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); }); return el; }
    function Engine(frame, options) {
        this.frame = frame; this.options = options || {}; this.selection = []; this.history = []; this.future = []; this.keys = new WeakMap(); this.nextKey = 1;
        this.tool = 'select'; this.zoom = 1; this.grid = false; this.snap = true; this.snapObjects = true; this.guides = []; this.clipboard = null; this.pen = []; this.nodePath = null; this.nodeIndex = null; this.playing = false;
        this.paper = global.paper ? new global.paper.PaperScope() : null; if (this.paper) this.paper.setup(document.createElement('canvas'));
    }
    Engine.prototype.mount = function () {
        var self = this;
        return new Promise(function (resolve) {
            self.frame.onload = function () {
                self.doc = self.frame.contentDocument;
                self.doc.body.style.cssText = 'margin:0;overflow:hidden;background:transparent;touch-action:none;';
                self.host = self.doc.getElementById('art');
                var sheet=self.doc.createElement('style');sheet.textContent='#art>svg:first-child{width:100%!important;height:100%!important;display:block!important}';self.doc.head.appendChild(sheet);
                self.doc.addEventListener('pointerdown', self.down.bind(self)); self.doc.addEventListener('pointermove', self.move.bind(self)); self.doc.addEventListener('pointerup', self.up.bind(self));
                self.doc.addEventListener('dblclick', self.double.bind(self)); self.doc.addEventListener('keydown', function (e) { if (self.options.onKey) self.options.onKey(e); });
                self.doc.addEventListener('keyup',function(e){if(e.code==='Space')self.spacePan=false;});
                self.doc.addEventListener('wheel',function(e){if((e.ctrlKey||e.metaKey)&&self.options.onZoom){e.preventDefault();self.options.onZoom(e.deltaY);}}, {passive:false});
                resolve(self);
            };
            self.frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; img-src data:; style-src \'unsafe-inline\'; font-src \'none\'"></head><body><div id="art" style="width:100vw;height:100vh;position:relative"></div></body></html>';
        });
    };
    Engine.prototype.key = function (el) { if (!this.keys.has(el)) this.keys.set(el, this.nextKey++); return this.keys.get(el); };
    Engine.prototype.elements = function () { return Array.from(this.svg.querySelectorAll('*')).filter(function (el) { return DRAWABLE.indexOf(el.localName) >= 0 && !el.closest('defs,clipPath,mask,pattern,marker'); }); };
    Engine.prototype.byKey = function (key) { var self = this; return this.elements().find(function (el) { return self.key(el) === key; }); };
    Engine.prototype.metadata = function () { return this.meta; };
    Engine.prototype.readMeta = function () {
        this.meta = { version: 1, duration: 4, loop: true, tracks: {} };
        var el = this.svg.querySelector('metadata[data-svg-studio="1"]');
        if (el) { try { var m = JSON.parse(el.textContent); if (m.version === 1 && m.tracks && typeof m.tracks === 'object' && !Array.isArray(m.tracks)) { this.meta = m; this.meta.duration = Math.min(120, Math.max(.1, num(m.duration,4))); } } catch (ignored) {} }
    };
    Engine.prototype.writeMeta = function (root) {
        var el = root.querySelector('metadata[data-svg-studio="1"]');
        if (!el) { el = make(root.ownerDocument, 'metadata', { 'data-svg-studio':'1' }); root.appendChild(el); }
        el.textContent = JSON.stringify(this.meta);
    };
    Engine.prototype.load = function (source, reset) {
        var root = parse(source); this.stop(); this.keys = new WeakMap(); this.selection = []; this.pen = []; this.nodePath = null; this.nodeIndex = null;
        this.svg = this.doc.importNode(root, true); this.host.replaceChildren(this.svg); this.readMeta();
        if (!this.svg.getAttribute('viewBox')) { var w = parseFloat(this.svg.getAttribute('width')) || 800, h = parseFloat(this.svg.getAttribute('height')) || 600; this.svg.setAttribute('viewBox','0 0 '+w+' '+h); }
        var vb = this.viewBox(); this.width = Math.min(8192,Math.max(1,parseFloat(this.svg.getAttribute('width')) || vb[2])); this.height = Math.min(8192,Math.max(1,parseFloat(this.svg.getAttribute('height')) || vb[3]));
        if (this.svg.pauseAnimations) this.svg.pauseAnimations();
        this.overlay = make(this.doc, 'svg', {viewBox:this.svg.getAttribute('viewBox'),preserveAspectRatio:this.svg.getAttribute('preserveAspectRatio') || 'xMidYMid meet'});
        this.overlay.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;overflow:visible;pointer-events:none;z-index:2147483647'; this.host.appendChild(this.overlay);
        this.setZoom(this.zoom);
        if (reset !== false) { this.history = [this.source()]; this.future = []; }
        this.refresh();
    };
    Engine.prototype.source = function (metadata) {
        var root = this.svg.cloneNode(true);
        if (metadata !== false) this.writeMeta(root); else Array.from(root.querySelectorAll('metadata[data-svg-studio]')).forEach(function (el) { el.remove(); });
        return serialize(root);
    };
    Engine.prototype.commit = function () {
        if (this.previewBase) this.stop();
        var source = this.source();
        if (this.history[this.history.length - 1] !== source) { this.history.push(source); if (this.history.length > 80) this.history.shift(); this.future = []; if (this.options.onChange) this.options.onChange(source); }
        this.refresh();
    };
    Engine.prototype.undo = function () { if (this.history.length < 2) return; this.future.push(this.history.pop()); this.load(this.history[this.history.length - 1], false); if (this.options.onChange) this.options.onChange(this.source()); };
    Engine.prototype.redo = function () { if (!this.future.length) return; var s = this.future.pop(); this.history.push(s); this.load(s, false); if (this.options.onChange) this.options.onChange(this.source()); };
    Engine.prototype.setZoom = function (zoom) { this.zoom = Math.min(8, Math.max(.1,num(zoom,1))); this.frame.style.width = this.width*this.zoom+'px'; this.frame.style.height = this.height*this.zoom+'px'; if(this.svg) this.drawOverlay(); };
    Engine.prototype.viewBox = function () { return (this.svg.getAttribute('viewBox') || '0 0 800 600').trim().split(/[\s,]+/).map(Number); };
    Engine.prototype.point = function (event) { var p = this.svg.createSVGPoint(); p.x = event.clientX; p.y = event.clientY; return p.matrixTransform(this.svg.getScreenCTM().inverse()); };
    Engine.prototype.rootMatrix = function (el) { return this.svg.getCTM().inverse().multiply(el.getCTM()); };
    Engine.prototype.bounds = function (el) {
        try { var b = el.getBBox(), m = this.rootMatrix(el), p = this.svg.createSVGPoint(); var pts = [[b.x,b.y],[b.x+b.width,b.y],[b.x+b.width,b.y+b.height],[b.x,b.y+b.height]].map(function (a) { p.x=a[0];p.y=a[1]; return p.matrixTransform(m); }); var xs=pts.map(function(p){return p.x;}),ys=pts.map(function(p){return p.y;}); return {x:Math.min.apply(null,xs),y:Math.min.apply(null,ys),width:Math.max.apply(null,xs)-Math.min.apply(null,xs),height:Math.max.apply(null,ys)-Math.min.apply(null,ys)}; } catch (e) { return {x:0,y:0,width:0,height:0}; }
    };
    Engine.prototype.selectionBounds = function () { var self=this, boxes=this.selection.map(function(el){return self.bounds(el);}); if(!boxes.length)return null; var x=Math.min.apply(null,boxes.map(function(b){return b.x;})),y=Math.min.apply(null,boxes.map(function(b){return b.y;}));return {x:x,y:y,width:Math.max.apply(null,boxes.map(function(b){return b.x+b.width;}))-x,height:Math.max.apply(null,boxes.map(function(b){return b.y+b.height;}))-y}; };
    Engine.prototype.locked = function (el) { return !!el.closest('[data-locked="true"]'); };
    Engine.prototype.select = function (el, multi) {
        this.nodePath = null; this.nodeIndex=null;
        if (!el) this.selection=[];
        else if (multi) { if(this.selection.indexOf(el)>=0)this.selection=this.selection.filter(function(e){return e!==el;});else this.selection.push(el); }
        else this.selection=[el];
        this.selection=this.selection.filter(function(e,i,all){return !all.some(function(parent){return parent!==e&&parent.contains(e);});}); this.refresh();
    };
    Engine.prototype.refresh = function () {
        if(!this.svg)return;
        this.selection=this.selection.filter(function(el){return el.isConnected;}); this.drawOverlay();
        var self=this, tree=[];
        function walk(parent,depth) { Array.from(parent.children).reverse().forEach(function(el){if(DRAWABLE.indexOf(el.localName)>=0){ tree.push({key:self.key(el),name:el.getAttribute('data-name')||el.id||el.localName,type:el.localName,depth:depth,selected:self.selection.indexOf(el)>=0,locked:self.locked(el),hidden:el.style.display==='none',animated:el.getAttribute('data-animatable')==='true',id:el.id||'',search:serialize(el).slice(0,1800).toLowerCase()});walk(el,depth+1);} }); }
        walk(this.svg,0);
        if(this.options.onState)this.options.onState({tree:tree,selection:this.inspect(),count:this.elements().length,undo:this.history.length>1,redo:!!this.future.length,width:this.width,height:this.height,viewBox:this.svg.getAttribute('viewBox'),background:this.svg.getAttribute('data-background')||'transparent',meta:this.meta});
    };
    Engine.prototype.inspect = function () {
        var el=this.selection[0];if(!el)return null;var b=this.selectionBounds(),style=this.doc.defaultView.getComputedStyle(el);
        return {key:this.key(el),count:this.selection.length,name:el.getAttribute('data-name')||'',id:el.id||'',className:el.getAttribute('class')||'',type:el.localName,x:+b.x.toFixed(2),y:+b.y.toFixed(2),width:+b.width.toFixed(2),height:+b.height.toFixed(2),fill:el.style.fill||el.getAttribute('fill')||style.fill,stroke:el.style.stroke||el.getAttribute('stroke')||style.stroke,strokeWidth:parseFloat(style.strokeWidth)||0,opacity:parseFloat(style.opacity),rotation:0,scaleX:1,scaleY:1,skewX:0,skewY:0,dash:el.getAttribute('stroke-dasharray')||'',cap:el.getAttribute('stroke-linecap')||'butt',join:el.getAttribute('stroke-linejoin')||'miter',text:el.localName==='text'?el.textContent:'',fontSize:parseFloat(style.fontSize)||32,fontFamily:el.getAttribute('font-family')||'DejaVu Sans',pivotX:num(el.getAttribute('data-pivot-x'),b.x+b.width/2),pivotY:num(el.getAttribute('data-pivot-y'),b.y+b.height/2),animatable:el.getAttribute('data-animatable')==='true',role:el.getAttribute('data-role')||'static',tags:el.getAttribute('data-tags')||'',description:el.getAttribute('data-description')||'',minX:el.getAttribute('data-move-x-min')||'',maxX:el.getAttribute('data-move-x-max')||'',minY:el.getAttribute('data-move-y-min')||'',maxY:el.getAttribute('data-move-y-max')||'',minRotation:el.getAttribute('data-rotation-min')||'',maxRotation:el.getAttribute('data-rotation-max')||'',joint:el.getAttribute('data-joint')||'',custom:el.getAttribute('data-animation')||'{}',d:el.getAttribute('d')||''};
    };
    Engine.prototype.drawOverlay = function () {
        if(!this.overlay)return;this.overlay.replaceChildren();var self=this,b=this.selectionBounds(),unit=this.viewBox()[2]/(this.width*this.zoom),size=7*unit;
        function line(x1,y1,x2,y2,color){self.overlay.appendChild(make(self.doc,'line',{x1:x1,y1:y1,x2:x2,y2:y2,stroke:color||'#8b5cf6','stroke-width':unit,'stroke-dasharray':4*unit}));}
        if(this.grid){var vb=this.viewBox();for(var x=Math.ceil(vb[0]/20)*20;x<vb[0]+vb[2];x+=20)line(x,vb[1],x,vb[1]+vb[3],'#94a3b833');for(var y=Math.ceil(vb[1]/20)*20;y<vb[1]+vb[3];y+=20)line(vb[0],y,vb[0]+vb[2],y,'#94a3b833');}
        this.guides.forEach(function(g){var vb=self.viewBox();if(g.axis==='x')line(g.value,vb[1],g.value,vb[1]+vb[3],'#06b6d4');else line(vb[0],g.value,vb[0]+vb[2],g.value,'#06b6d4');});
        if(this.nodePath){this.nodePath.children ? this.nodePath.children.forEach(function(path){self.drawNodes(path,unit);}) : this.drawNodes(this.nodePath,unit);return;}
        if(b){this.overlay.appendChild(make(this.doc,'rect',{x:b.x,y:b.y,width:b.width,height:b.height,fill:'none',stroke:'#8b5cf6','stroke-width':unit}));
            [['nw',b.x,b.y],['ne',b.x+b.width,b.y],['sw',b.x,b.y+b.height],['se',b.x+b.width,b.y+b.height]].forEach(function(a){var r=make(self.doc,'rect',{x:a[1]-size/2,y:a[2]-size/2,width:size,height:size,fill:'white',stroke:'#8b5cf6','stroke-width':unit,'data-handle':a[0]});r.style.pointerEvents='all';r.style.cursor=a[0]+'-resize';self.overlay.appendChild(r);});
            var cx=b.x+b.width/2;line(cx,b.y,cx,b.y-24*unit);var r=make(this.doc,'circle',{cx:cx,cy:b.y-24*unit,r:4*unit,fill:'#8b5cf6','data-handle':'rotate'});r.style.pointerEvents='all';r.style.cursor='grab';this.overlay.appendChild(r);
            var el=this.selection[0],px=num(el.getAttribute('data-pivot-x'),cx),py=num(el.getAttribute('data-pivot-y'),b.y+b.height/2);line(px-5*unit,py,px+5*unit,py,'#f97316');line(px,py-5*unit,px,py+5*unit,'#f97316');
        }
        if(this.pen.length){this.overlay.appendChild(make(this.doc,'polyline',{points:this.pen.map(function(p){return p.x+','+p.y;}).join(' '),fill:'none',stroke:'#8b5cf6','stroke-width':unit}));}
    };
    Engine.prototype.transform = function (el, rootDelta, base) {
        var parent = el.parentNode===this.svg?this.svg.createSVGMatrix():this.rootMatrix(el.parentNode), local=base||el.transform.baseVal.consolidate(), original=local&&local.matrix?local.matrix:local||this.svg.createSVGMatrix();
        el.setAttribute('transform',matrix(parent.inverse().multiply(rootDelta).multiply(parent).multiply(original)));
    };
    Engine.prototype.delta = function () { return this.svg.createSVGMatrix(); };
    Engine.prototype.translate = function (dx,dy) { var self=this;this.selection.forEach(function(el){if(!self.locked(el))self.transform(el,self.delta().translate(dx,dy));});this.commit(); };
    Engine.prototype.patch = function (values) {
        if(this.previewBase)this.stop();var self=this;
        if(values.id!==undefined){if(this.selection.length!==1)error('Edit IDs one element at a time.');if(values.id&&!ID.test(values.id))error('IDs must start with a letter or underscore and contain letters, digits, _, ., :, or -.');var old=this.selection[0].id;if(values.id!==old&&this.svg.querySelectorAll('[id]').length&&Array.from(this.svg.querySelectorAll('[id]')).some(function(e){return e.id===values.id;}))error('That ID already exists.');if(old&&values.id&&values.id!==old)this.renameReferences(old,values.id);}
        this.selection.forEach(function(el){if(self.locked(el))return;var b=self.bounds(el),cx=num(el.getAttribute('data-pivot-x'),b.x+b.width/2),cy=num(el.getAttribute('data-pivot-y'),b.y+b.height/2);
            Object.keys(values).forEach(function(k){var v=values[k];if(k==='x'||k==='y'){self.transform(el,self.delta().translate(k==='x'?num(v)-b.x:0,k==='y'?num(v)-b.y:0));}
                else if(k==='width'||k==='height'){if(num(v)<=0)error('Dimensions must be positive.');var sx=k==='width'?num(v)/Math.max(.001,b.width):1,sy=k==='height'?num(v)/Math.max(.001,b.height):1;self.transform(el,self.delta().translate(b.x,b.y).scaleNonUniform(sx,sy).translate(-b.x,-b.y));}
                else if(['rotation','scaleX','scaleY','skewX','skewY'].indexOf(k)>=0){var m=self.delta().translate(cx,cy);if(k==='rotation')m=m.rotate(num(v));else if(k==='scaleX'||k==='scaleY')m=m.scaleNonUniform(k==='scaleX'?num(v,1):1,k==='scaleY'?num(v,1):1);else m=k==='skewX'?m.skewX(num(v)):m.skewY(num(v));self.transform(el,m.translate(-cx,-cy));}
                else if(k==='text'){if(el.localName==='text')el.textContent=String(v);}
                else {var names={name:'data-name',className:'class',strokeWidth:'stroke-width',dash:'stroke-dasharray',cap:'stroke-linecap',join:'stroke-linejoin',fontSize:'font-size',fontFamily:'font-family',pivotX:'data-pivot-x',pivotY:'data-pivot-y',animatable:'data-animatable',role:'data-role',tags:'data-tags',description:'data-description',minX:'data-move-x-min',maxX:'data-move-x-max',minY:'data-move-y-min',maxY:'data-move-y-max',minRotation:'data-rotation-min',maxRotation:'data-rotation-max',joint:'data-joint',custom:'data-animation'};var attr=names[k]||k; if(['fill','stroke','opacity','strokeWidth','fontSize','fontFamily','cap','join','dash'].indexOf(k)>=0)el.style.removeProperty(attr); el.setAttribute(attr,String(v));}
            });
        });this.commit();
    };
    Engine.prototype.renameReferences = function (oldId,newId) {
        Array.from(this.svg.querySelectorAll('*')).forEach(function(el){Array.from(el.attributes).forEach(function(a){if(a.localName==='href'&&a.value==='#'+oldId)el.setAttributeNS(a.namespaceURI,a.name,'#'+newId);else if(a.value.indexOf('url(')>=0)el.setAttributeNS(a.namespaceURI,a.name,a.value.replace(/url\(\s*["']?#([^)'"\s]+)["']?\s*\)/g,function(s,id){return id===oldId?'url(#'+newId+')':s;}));});if(el.localName==='style')el.textContent=el.textContent.replace(new RegExp('#'+oldId.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')+'(?=[\\s.{:#>+~,\\[])','g'),'#'+newId);});
        if(this.meta.tracks[oldId]){this.meta.tracks[newId]=this.meta.tracks[oldId];delete this.meta.tracks[oldId];}
    };
    Engine.prototype.uniqueId = function (base) {var ids=new Set(Array.from(this.svg.querySelectorAll('[id]')).map(function(el){return el.id;}));if(this.svg.id)ids.add(this.svg.id);var n=1,id=(base||'part').replace(/[^\w.-]/g,'-');if(!/^[A-Za-z_]/.test(id))id='part-'+id;while(ids.has(id))id=(base||'part')+'-'+n++;return id;};
    Engine.prototype.ensureIds = function () {var self=this,seen=new Set();[this.svg].concat(Array.from(this.svg.querySelectorAll('*'))).forEach(function(el){if(DRAWABLE.indexOf(el.localName)<0)return;if(!el.id||seen.has(el.id)||!ID.test(el.id))el.id=self.uniqueId(el.localName);seen.add(el.id);});this.commit();};
    Engine.prototype.add = function (type,attrs,text,defer) {var el=make(this.doc,type,Object.assign({id:this.uniqueId(type),fill:'#8b5cf6'},attrs||{}));if(text)el.textContent=text;this.svg.appendChild(el);this.select(el);if(!defer)this.commit();return el;};
    Engine.prototype.remove = function () {var self=this;this.selection.forEach(function(el){if(!self.locked(el)){delete self.meta.tracks[el.id];el.remove();}});this.selection=[];this.nodePath=null;this.commit();};
    Engine.prototype.copy = function (cut) {this.clipboard=this.selection.map(function(el){return el.cloneNode(true);});if(cut)this.remove();};
    Engine.prototype.paste = function (duplicate) {if(duplicate)this.copy(false);if(!this.clipboard)return;var self=this,all=this.clipboard.map(function(el){return el.cloneNode(true);}),mapped={};all.forEach(function(el){[el].concat(Array.from(el.querySelectorAll('*'))).forEach(function(child){if(child.id){var old=child.id;child.id=self.uniqueId(old+'-copy');mapped[old]=child.id;} });self.svg.appendChild(el);});all.forEach(function(el){[el].concat(Array.from(el.querySelectorAll('*'))).forEach(function(child){Array.from(child.attributes).forEach(function(a){if(a.localName==='href'&&mapped[a.value.slice(1)])child.setAttributeNS(a.namespaceURI,a.name,'#'+mapped[a.value.slice(1)]);else if(a.value.indexOf('url(')>=0)child.setAttributeNS(a.namespaceURI,a.name,a.value.replace(/url\(#([^)]+)\)/g,function(s,id){return mapped[id]?'url(#'+mapped[id]+')':s;}));});});self.transform(el,self.delta().translate(16,16));});Object.keys(mapped).forEach(function(id){if(self.meta.tracks[id])self.meta.tracks[mapped[id]]=JSON.parse(JSON.stringify(self.meta.tracks[id]));});this.selection=all;this.commit();};
    Engine.prototype.group = function () {if(this.selection.length<2)return;var self=this,parent=this.selection[0].parentNode;if(this.selection.some(function(el){return el.parentNode!==parent||self.locked(el);}))error('Group unlocked elements with the same parent.');var group=make(this.doc,'g',{id:this.uniqueId('group'),'data-name':'Group'});parent.insertBefore(group,this.selection[0]);Array.from(parent.children).filter(function(el){return self.selection.indexOf(el)>=0;}).forEach(function(el){group.appendChild(el);});this.selection=[group];this.commit();};
    Engine.prototype.ungroup = function () {var self=this,result=[];this.selection.forEach(function(el){if(el.localName!=='g'||self.locked(el))return;var t=el.transform.baseVal.consolidate(),parent=el.parentNode;Array.from(el.children).forEach(function(child){var own=child.transform&&child.transform.baseVal.consolidate();if(t&&child.transform)child.setAttribute('transform',matrix(t.matrix.multiply(own?own.matrix:self.delta())));['fill','stroke','stroke-width','opacity','font-family','font-size'].forEach(function(a){if(el.hasAttribute(a)&&!child.hasAttribute(a))child.setAttribute(a,el.getAttribute(a));});parent.insertBefore(child,el);result.push(child);});el.remove();});this.selection=result;this.commit();};
    Engine.prototype.reparent = function (key,targetKey,inside) {var el=this.byKey(key),target=this.byKey(targetKey);if(!el||!target||el===target||el.contains(target)||this.locked(el)||this.locked(target))return;var before=this.rootMatrix(el),parent=inside&&target.localName==='g'?target:target.parentNode;parent.insertBefore(el,parent===target?null:target);var m=parent===this.svg?this.delta():this.rootMatrix(parent);el.setAttribute('transform',matrix(m.inverse().multiply(before)));this.commit();};
    Engine.prototype.layer = function (direction) {var self=this;this.selection.forEach(function(el){if(self.locked(el))return;var p=el.parentNode;if(direction==='front')p.appendChild(el);if(direction==='back')p.insertBefore(el,p.firstChild);if(direction==='forward'&&el.nextElementSibling)p.insertBefore(el.nextElementSibling,el);if(direction==='backward'&&el.previousElementSibling)p.insertBefore(el,el.previousElementSibling);});this.commit();};
    Engine.prototype.toggle = function (key,what) {var el=this.byKey(key);if(!el)return;if(what==='lock')el.setAttribute('data-locked',el.getAttribute('data-locked')==='true'?'false':'true');else {if(this.locked(el))return;el.style.display=el.style.display==='none'?'':'none';}this.commit();};
    Engine.prototype.align = function (kind) {var self=this,box=this.selectionBounds();if(!box)return;var vb=this.viewBox();if(this.selection.length===1)box={x:vb[0],y:vb[1],width:vb[2],height:vb[3]};this.selection.forEach(function(el){if(self.locked(el))return;var b=self.bounds(el),dx=0,dy=0;if(kind==='left')dx=box.x-b.x;if(kind==='center')dx=box.x+box.width/2-b.x-b.width/2;if(kind==='right')dx=box.x+box.width-b.x-b.width;if(kind==='top')dy=box.y-b.y;if(kind==='middle')dy=box.y+box.height/2-b.y-b.height/2;if(kind==='bottom')dy=box.y+box.height-b.y-b.height;self.transform(el,self.delta().translate(dx,dy));});this.commit();};
    Engine.prototype.distribute = function (axis) {if(this.selection.length<3)return;var self=this,items=this.selection.map(function(el){return {el:el,b:self.bounds(el)};}).sort(function(a,b){return a.b[axis]-b.b[axis];}),dim=axis==='x'?'width':'height',first=items[0].b[axis],last=items[items.length-1].b,space=(last[axis]+last[dim]-first-items.reduce(function(sum,i){return sum+i.b[dim];},0))/(items.length-1),cursor=first;items.forEach(function(i){if(!self.locked(i.el))self.transform(i.el,self.delta().translate(axis==='x'?cursor-i.b.x:0,axis==='y'?cursor-i.b.y:0));cursor+=i.b[dim]+space;});this.commit();};
    Engine.prototype.canvas = function (w,h,vb,bg) {w=num(w);h=num(h);var parts=String(vb).trim().split(/[\s,]+/).map(Number);if(w<1||h<1||w>8192||h>8192||parts.length!==4||parts.some(function(n){return !Number.isFinite(n);})||parts[2]<=0||parts[3]<=0)error('Set dimensions from 1–8192 and a viewBox with four numbers and positive width/height.');this.width=w;this.height=h;this.svg.setAttribute('width',w);this.svg.setAttribute('height',h);this.svg.setAttribute('viewBox',parts.join(' '));this.svg.setAttribute('data-background',bg);this.overlay.setAttribute('viewBox',parts.join(' '));this.setZoom(this.zoom);this.commit();};
    Engine.prototype.snapPoint = function (p) {if(!this.snap)return p;var self=this,vb=this.viewBox(),xs=[vb[0],vb[0]+vb[2]/2,vb[0]+vb[2]],ys=[vb[1],vb[1]+vb[3]/2,vb[1]+vb[3]],threshold=6/this.zoom;if(this.grid){p.x=Math.round(p.x/20)*20;p.y=Math.round(p.y/20)*20;}this.guides.forEach(function(g){(g.axis==='x'?xs:ys).push(g.value);});if(this.snapObjects)this.elements().forEach(function(el){if(self.selection.some(function(s){return s===el||s.contains(el);}))return;var b=self.bounds(el);xs.push(b.x,b.x+b.width/2,b.x+b.width);ys.push(b.y,b.y+b.height/2,b.y+b.height);});['x','y'].forEach(function(a){var candidates=a==='x'?xs:ys,closest=candidates.sort(function(x,y){return Math.abs(x-p[a])-Math.abs(y-p[a]);})[0];if(Math.abs(closest-p[a])<threshold)p[a]=closest;});return p;};
    Engine.prototype.down = function (e) {
        if(e.button!==0&&e.button!==1)return;if(this.previewBase)this.stop();var p=this.point(e),self=this,target=e.target,handle=target.getAttribute&&target.getAttribute('data-handle');e.preventDefault();
        try{this.svg.setPointerCapture(e.pointerId);}catch(ignored){}
        if(this.tool==='pan'||e.button===1||this.spacePan){this.drag={mode:'pan',x:e.screenX,y:e.screenY};return;}
        if(target.hasAttribute&&target.hasAttribute('data-node')){this.nodeIndex=Number(target.getAttribute('data-node'));this.nodePart=Number(target.getAttribute('data-part')||0);this.drag={mode:'node',handle:target.getAttribute('data-control')||'point'};return;}
        if(this.tool==='pivot'&&this.selection.length){this.patch({pivotX:p.x,pivotY:p.y});return;}
        if(this.tool==='eyedropper'){var hit=target.closest&&target.closest('path,rect,circle,ellipse,polygon,text');if(hit&&this.svg.contains(hit)&&this.options.onColor)this.options.onColor(this.doc.defaultView.getComputedStyle(hit).fill);return;}
        if(this.tool==='pen'||this.tool==='bezier'){this.pen.push(this.snapPoint(p));this.drawOverlay();return;}
        if(['rect','ellipse','circle','polygon','star','line','freehand','text'].indexOf(this.tool)>=0){if(this.tool==='text'){this.add('text',{x:p.x,y:p.y,'font-size':32,'font-family':'DejaVu Sans'},'Your text');this.tool='select';return;}p=this.snapPoint(p);this.drag={mode:'draw',start:p,points:[p],el:this.add(this.tool==='freehand'?'path':this.tool==='star'||this.tool==='polygon'?'polygon':this.tool==='circle'?'ellipse':this.tool,{fill:this.tool==='line'||this.tool==='freehand'?'none':(this.options.fill||'#8b5cf6'),stroke:this.tool==='line'||this.tool==='freehand'?'#334155':'none','stroke-width':2},null,true)};return;}
        if(!handle){var el=target.closest&&target.closest(DRAWABLE.filter(function(t){return t!=='g'&&t!=='symbol';}).join(','));if(!el||!this.svg.contains(el)) {if(!e.shiftKey)this.select(null);this.drag={mode:'marquee',start:p,add:e.shiftKey};return;}if(!e.altKey){while(el.parentNode!==this.svg&&el.parentNode.localName==='g')el=el.parentNode;}if(this.selection.indexOf(el)<0||e.shiftKey)this.select(el,e.shiftKey);if(this.tool==='nodes'){this.editNodes();return;}}
        if(!this.selection.length)return;
        this.drag={mode:handle||'move',start:p,box:this.selectionBounds(),bases:this.selection.map(function(el){var t=el.transform.baseVal.consolidate();return {el:el,m:t?t.matrix:self.delta()};})};
    };
    Engine.prototype.move = function (e) {
        if(!this.drag)return;var d=this.drag,p=this.point(e),self=this; e.preventDefault();
        if(d.mode==='pan'){if(this.options.onPan)this.options.onPan(e.screenX-d.x,e.screenY-d.y);d.x=e.screenX;d.y=e.screenY;return;}
        if(d.mode==='node'){var paths=this.nodePath.children||[this.nodePath],path=paths[this.nodePart||0],segment=path&&path.segments[this.nodeIndex];if(!segment)return;var el=this.selection[0],local=this.svg.createSVGPoint();local.x=p.x;local.y=p.y;local=local.matrixTransform(this.rootMatrix(el).inverse());if(d.handle==='point')segment.point=new this.paper.Point(local.x,local.y);else segment[d.handle]=new this.paper.Point(local.x-segment.point.x,local.y-segment.point.y);this.updateNodes();return;}
        if(d.mode==='marquee'){this.drawOverlay();this.overlay.appendChild(make(this.doc,'rect',{x:Math.min(p.x,d.start.x),y:Math.min(p.y,d.start.y),width:Math.abs(p.x-d.start.x),height:Math.abs(p.y-d.start.y),fill:'#8b5cf61a',stroke:'#8b5cf6','stroke-width':1/this.zoom}));d.end=p;return;}
        if(d.mode==='draw'){p=this.snapPoint(p);var x=Math.min(p.x,d.start.x),y=Math.min(p.y,d.start.y),w=Math.abs(p.x-d.start.x),h=Math.abs(p.y-d.start.y);if(e.shiftKey)h=w;var attrs={};if(this.tool==='rect')attrs={x:x,y:y,width:w,height:h};if(this.tool==='ellipse'||this.tool==='circle')attrs={cx:x+w/2,cy:y+h/2,rx:w/2,ry:this.tool==='circle'?w/2:h/2};if(this.tool==='line')attrs={x1:d.start.x,y1:d.start.y,x2:p.x,y2:p.y};if(this.tool==='freehand'){d.points.push(p);attrs={d:'M'+d.points.map(function(q){return q.x+' '+q.y;}).join(' L')};}if(this.tool==='polygon'||this.tool==='star'){var n=this.tool==='star'?10:6,cx=d.start.x,cy=d.start.y,r=Math.hypot(p.x-cx,p.y-cy);attrs={points:Array.from({length:n},function(_,i){var rad=r*(self.tool==='star'&&i%2?.45:1),a=-Math.PI/2+i*Math.PI*2/n;return (cx+Math.cos(a)*rad)+','+(cy+Math.sin(a)*rad);}).join(' ')};}Object.keys(attrs).forEach(function(k){d.el.setAttribute(k,attrs[k]);});this.drawOverlay();return;}
        var dx=p.x-d.start.x,dy=p.y-d.start.y,m=this.delta(),b=d.box;if(d.mode==='move'){var snapped=this.snapPoint({x:b.x+dx,y:b.y+dy});dx=snapped.x-b.x;dy=snapped.y-b.y;if(e.shiftKey){if(Math.abs(dx)>Math.abs(dy))dy=0;else dx=0;}m=m.translate(dx,dy);}
        else if(d.mode==='rotate'){var cx=b.x+b.width/2,cy=b.y+b.height/2,angle=(Math.atan2(p.y-cy,p.x-cx)-Math.atan2(d.start.y-cy,d.start.x-cx))*180/Math.PI;if(e.shiftKey)angle=Math.round(angle/15)*15;m=m.translate(cx,cy).rotate(angle).translate(-cx,-cy);}
        else {var left=d.mode.indexOf('w')>=0,top=d.mode.indexOf('n')>=0,ax=left?b.x+b.width:b.x,ay=top?b.y+b.height:b.y,sx=Math.max(.01,(b.width+(left?-dx:dx))/Math.max(.001,b.width)),sy=Math.max(.01,(b.height+(top?-dy:dy))/Math.max(.001,b.height));if(e.shiftKey)sy=sx;m=m.translate(ax,ay).scaleNonUniform(sx,sy).translate(-ax,-ay);}
        d.bases.forEach(function(i){if(!self.locked(i.el))self.transform(i.el,m,i.m);});this.drawOverlay();
    };
    Engine.prototype.up = function () {if(!this.drag)return;var d=this.drag,self=this;this.drag=null;if(d.mode==='marquee'&&d.end){var x=Math.min(d.start.x,d.end.x),y=Math.min(d.start.y,d.end.y),x2=Math.max(d.start.x,d.end.x),y2=Math.max(d.start.y,d.end.y);var selected=this.elements().filter(function(el){var b=self.bounds(el);return el.parentNode===self.svg&&!self.locked(el)&&b.x>=x&&b.y>=y&&b.x+b.width<=x2&&b.y+b.height<=y2;});this.selection=d.add?this.selection.concat(selected):selected;}if(d.mode!=='pan')this.commit();};
    Engine.prototype.double = function (e) {if(this.tool==='pen'||this.tool==='bezier'){this.finishPen(e.shiftKey);return;}if(this.tool==='nodes'&&this.nodePath){var p=this.point(e),el=this.selection[0],q=this.svg.createSVGPoint();q.x=p.x;q.y=p.y;q=q.matrixTransform(this.rootMatrix(el).inverse());var item=this.nodePath,loc=item.getNearestLocation(new this.paper.Point(q.x,q.y));if(loc){loc.curve.divideAtTime(loc.time);this.updateNodes();this.commit();}}};
    Engine.prototype.finishPen = function (closed) {if(this.pen.length<2){this.pen=[];return;}var pts=this.pen.slice();if(pts.length>2&&Math.hypot(pts[pts.length-1].x-pts[pts.length-2].x,pts[pts.length-1].y-pts[pts.length-2].y)<.01)pts.pop();var d='M'+pts.map(function(p){return p.x+' '+p.y;}).join(' L');if(this.tool==='bezier'&&this.paper){this.paper.project.clear();var path=new this.paper.Path({segments:pts.map(function(p){return [p.x,p.y];}),closed:!!closed});path.smooth({type:'catmull-rom',factor:.5});d=path.pathData;}else if(closed)d+=' Z';this.pen=[];this.add('path',{d:d,fill:closed?(this.options.fill||'#8b5cf6'):'none',stroke:'#8b5cf6','stroke-width':2});this.tool='select';};
    Engine.prototype.geometry = function (el) {if(!this.paper)error('Geometry library is unavailable. Reload the workspace.');this.paper.project.clear();var clone=el.cloneNode(true);clone.removeAttribute('transform');var item=this.paper.project.importSVG(clone,{insert:false,expandShapes:true});if(!item)error('This element cannot be converted to a path.');if(item.className==='Shape')item=item.toPath(false);return item;};
    Engine.prototype.toPath = function () {var self=this;this.selection.forEach(function(el){if(self.locked(el))return;if(el.localName==='text')error('Use Outline text for text.');if(['rect','circle','ellipse','polygon','polyline','line','path'].indexOf(el.localName)<0)error('Select simple shapes to convert.');var item=self.geometry(el),newEl=make(self.doc,'path');Array.from(el.attributes).forEach(function(a){if(['x','y','cx','cy','r','rx','ry','width','height','points','x1','y1','x2','y2'].indexOf(a.localName)<0)newEl.setAttributeNS(a.namespaceURI,a.name,a.value);});newEl.setAttribute('d',item.pathData);el.replaceWith(newEl);self.selection[self.selection.indexOf(el)]=newEl;});this.commit();};
    Engine.prototype.boolean = function (operation) {if(this.selection.length<2)error('Select at least two shapes.');if(this.selection.some(this.locked.bind(this)))error('Unlock the selected shapes first.');var self=this,selected=this.selection.slice(),items=selected.map(function(el){if(['path','rect','circle','ellipse','polygon','polyline'].indexOf(el.localName)<0)error('Boolean operations support paths and shapes.');var item=self.geometry(el),m=self.rootMatrix(el);item.transform(new self.paper.Matrix(m.a,m.b,m.c,m.d,m.e,m.f));return item;});var result=items[0];items.slice(1).forEach(function(item){result=result[operation](item,{insert:false});});var out=make(this.doc,'path',{id:this.uniqueId('combined'),d:result.pathData,fill:this.doc.defaultView.getComputedStyle(selected[0]).fill,'fill-rule':'evenodd'});this.svg.appendChild(out);selected.forEach(function(el){el.remove();});this.selection=[out];this.commit();};
    Engine.prototype.editNodes = function () {if(this.selection.length!==1||this.selection[0].localName!=='path')error('Select one path. Convert a shape to a path first.');if(this.locked(this.selection[0]))return;this.nodePath=this.geometry(this.selection[0]);this.nodeIndex=null;this.drawOverlay();};
    Engine.prototype.drawNodes = function (path,unit) {var self=this,el=this.selection[0],m=this.rootMatrix(el),part=this.nodePath.children?this.nodePath.children.indexOf(path):0;path.segments.forEach(function(seg,i){var p=self.svg.createSVGPoint();function pt(v){p.x=v.x;p.y=v.y;return p.matrixTransform(m);}var anchor=pt(seg.point);['handleIn','handleOut'].forEach(function(k){var v=seg[k];if(!v.length)return;var hp=pt(seg.point.add(v));self.overlay.appendChild(make(self.doc,'line',{x1:anchor.x,y1:anchor.y,x2:hp.x,y2:hp.y,stroke:'#f97316','stroke-width':unit}));var h=make(self.doc,'circle',{cx:hp.x,cy:hp.y,r:3*unit,fill:'#f97316','data-node':i,'data-part':part,'data-control':k});h.style.pointerEvents='all';self.overlay.appendChild(h);});var r=make(self.doc,'rect',{x:anchor.x-3*unit,y:anchor.y-3*unit,width:6*unit,height:6*unit,fill:i===self.nodeIndex?'#8b5cf6':'white',stroke:'#8b5cf6','stroke-width':unit,'data-node':i,'data-part':part});r.style.pointerEvents='all';self.overlay.appendChild(r);});};
    Engine.prototype.updateNodes = function () {if(this.nodePath&&this.selection[0]){this.selection[0].setAttribute('d',this.nodePath.pathData);this.drawOverlay();}};
    Engine.prototype.deleteNode = function () {if(!this.nodePath||this.nodeIndex===null)return;var path=(this.nodePath.children||[this.nodePath])[this.nodePart||0];if(path.segments.length<=2)error('A path needs at least two anchors.');path.removeSegment(this.nodeIndex);this.nodeIndex=null;this.updateNodes();this.commit();};
    Engine.prototype.gradient = function (radial,c1,c2) {var id=this.uniqueId('gradient'),defs=this.svg.querySelector('defs');if(!defs){defs=make(this.doc,'defs');this.svg.insertBefore(defs,this.svg.firstChild);}var g=make(this.doc,radial?'radialGradient':'linearGradient',{id:id});g.appendChild(make(this.doc,'stop',{offset:'0%','stop-color':c1}));g.appendChild(make(this.doc,'stop',{offset:'100%','stop-color':c2}));defs.appendChild(g);this.patch({fill:'url(#'+id+')'});};
    Engine.prototype.effect = function (kind,amount) {var id=this.uniqueId(kind),defs=this.svg.querySelector('defs');if(!defs){defs=make(this.doc,'defs');this.svg.insertBefore(defs,this.svg.firstChild);}var f=make(this.doc,'filter',{id:id,x:'-50%',y:'-50%',width:'200%',height:'200%'});f.appendChild(make(this.doc,kind==='blur'?'feGaussianBlur':'feDropShadow',kind==='blur'?{stdDeviation:amount}:{dx:2,dy:4,stdDeviation:amount,'flood-color':'#0f172a','flood-opacity':.3}));defs.appendChild(f);this.patch({filter:'url(#'+id+')'});};
    Engine.prototype.replaceColor = function (from,to) {safeValue(to);var count=0;Array.from(this.svg.querySelectorAll('*')).forEach(function(el){['fill','stroke','stop-color','flood-color'].forEach(function(a){if((el.getAttribute(a)||'').toLowerCase()===from.toLowerCase()){el.setAttribute(a,to);count++;}if((el.style.getPropertyValue(a)||'').toLowerCase()===from.toLowerCase()){el.style.setProperty(a,to);count++;}});});this.commit();return count;};
    Engine.prototype.symbol = function () {if(this.selection.length!==1)error('Select one element or group to create a symbol.');var el=this.selection[0];if(this.locked(el))return;var defs=this.svg.querySelector('defs');if(!defs){defs=make(this.doc,'defs');this.svg.insertBefore(defs,this.svg.firstChild);}var symbol=make(this.doc,'symbol',{id:this.uniqueId('symbol'),overflow:'visible'}),copy=el.cloneNode(true);copy.removeAttribute('id');symbol.appendChild(copy);defs.appendChild(symbol);var use=make(this.doc,'use',{id:el.id||this.uniqueId('instance'),href:'#'+symbol.id});el.replaceWith(use);this.selection=[use];this.commit();};
    Engine.prototype.manifest = function () {var self=this;function walk(el){return {id:el.id||null,name:el.getAttribute('data-name')||el.id||el.localName,type:el.localName,attributes:Object.fromEntries(Array.from(el.attributes).map(function(a){return [a.name,a.value];})),bounds:self.bounds(el),children:Array.from(el.children).filter(function(c){return DRAWABLE.indexOf(c.localName)>=0;}).map(walk)};}return {version:1,width:this.width,height:this.height,viewBox:this.viewBox(),animation:this.meta,root:walk(this.svg),issues:validateReferences(this.svg,false)};};
    Engine.prototype.keyframe = function (id,time,values,easing) {if(!id)error('Assign a unique ID before adding keyframes.');if(['__proto__','constructor','prototype'].indexOf(id)>=0)error('Choose a different ID for animation.');if(validateReferences(this.svg,false).some(function(s){return s==='Duplicate ID: '+id;}))error('Fix duplicate IDs before animating.');if(!this.meta.tracks[id])this.meta.tracks[id]=[];var frames=this.meta.tracks[id],frame={time:Math.min(this.meta.duration,Math.max(0,num(time))),values:values,easing:easing||'linear'};var index=frames.findIndex(function(f){return Math.abs(f.time-frame.time)<.001;});if(index>=0)frames[index]=frame;else frames.push(frame);frames.sort(function(a,b){return a.time-b.time;});this.commit();};
    Engine.prototype.removeKeyframe = function (id,time) {if(this.meta.tracks[id])this.meta.tracks[id]=this.meta.tracks[id].filter(function(f){return Math.abs(f.time-time)>.001;});this.commit();};
    function ease(t,name) {if(name==='ease-in')return t*t;if(name==='ease-out')return 1-(1-t)*(1-t);if(name==='ease-in-out')return t<.5?2*t*t:1-Math.pow(-2*t+2,2)/2;return t;}
    function interpolate(a,b,t,key) {if(key==='fill'||key==='stroke'){var ca=/^#([0-9a-f]{6})$/i.exec(a),cb=/^#([0-9a-f]{6})$/i.exec(b);if(ca&&cb)return '#'+[0,2,4].map(function(i){return Math.round(parseInt(ca[1].slice(i,i+2),16)*(1-t)+parseInt(cb[1].slice(i,i+2),16)*t).toString(16).padStart(2,'0');}).join('');return t<.5?a:b;}if(key==='d'){var commands=String(a).replace(/[-+]?(?:\d*\.)?\d+(?:e[-+]?\d+)?/gi,'#');if(commands!==String(b).replace(/[-+]?(?:\d*\.)?\d+(?:e[-+]?\d+)?/gi,'#'))return a;var nums=String(b).match(/[-+]?(?:\d*\.)?\d+(?:e[-+]?\d+)?/gi)||[],i=0;return String(a).replace(/[-+]?(?:\d*\.)?\d+(?:e[-+]?\d+)?/gi,function(n){return num(n)*(1-t)+num(nums[i++])*t;});}return num(a)*(1-t)+num(b)*t;}
    Engine.prototype.constrain = function(el,key,value){var attr=key==='x'?'data-move-x':key==='y'?'data-move-y':'data-rotation',min=el.getAttribute(attr+'-min'),max=el.getAttribute(attr+'-max');value=num(value);if(min!==null&&min!=='')value=Math.max(num(min),value);if(max!==null&&max!=='')value=Math.min(num(max),value);return value;};
    Engine.prototype.capture = function () {if(this.previewBase)return;this.previewBase=new Map();var self=this;Object.keys(this.meta.tracks).forEach(function(id){var el=Array.from(self.svg.querySelectorAll('[id]')).find(function(el){return el.id===id;});if(el)self.previewBase.set(el,Array.from(el.attributes).map(function(a){return [a.namespaceURI,a.name,a.value];}));});};
    Engine.prototype.restorePreview = function () {if(!this.previewBase)return;this.previewBase.forEach(function(attrs,el){Array.from(el.attributes).forEach(function(a){el.removeAttributeNode(a);});attrs.forEach(function(a){el.setAttributeNS(a[0],a[1],a[2]);});});};
    Engine.prototype.preview = function (time) {
        this.capture();this.restorePreview();var self=this;
        Object.keys(this.meta.tracks).forEach(function(id){var el=Array.from(self.previewBase.keys()).find(function(el){return el.id===id;});if(!el)return;var fs=self.meta.tracks[id];if(!Array.isArray(fs)||!fs.length)return;var left=fs[0],right=fs[fs.length-1];for(var i=0;i<fs.length-1;i++){if(time>=fs[i].time&&time<=fs[i+1].time){left=fs[i];right=fs[i+1];break;}}if(time<=fs[0].time)right=left=fs[0];if(time>=fs[fs.length-1].time)right=left=fs[fs.length-1];var t=left===right?0:ease((time-left.time)/(right.time-left.time),left.easing),v={};Object.keys(left.values||{}).forEach(function(k){v[k]=interpolate(left.values[k],(right.values||{})[k]===undefined?left.values[k]:right.values[k],t,k);});v.x=self.constrain(el,'x',v.x);v.y=self.constrain(el,'y',v.y);var b=self.bounds(el),px=num(el.getAttribute('data-pivot-x'),b.x+b.width/2),py=num(el.getAttribute('data-pivot-y'),b.y+b.height/2),m=self.delta().translate(num(v.x),num(v.y)).translate(px,py).rotate(num(v.rotation)).scaleNonUniform(num(v.scaleX,1),num(v.scaleY,1)).translate(-px,-py);if(v.rotation!==undefined){var min=el.getAttribute('data-rotation-min'),max=el.getAttribute('data-rotation-max'),angle=v.rotation;if(min!==null&&min!=='')angle=Math.max(num(min),angle);if(max!==null&&max!=='')angle=Math.min(num(max),angle);m=self.delta().translate(num(v.x),num(v.y)).translate(px,py).rotate(angle).scaleNonUniform(num(v.scaleX,1),num(v.scaleY,1)).translate(-px,-py);}self.transform(el,m);['opacity','fill','stroke','d'].forEach(function(k){if(v[k]!==undefined){el.style.removeProperty(k);el.setAttribute(k,v[k]);}});});this.overlay.replaceChildren();
    };
    Engine.prototype.stop = function () {this.playing=false;if(this.raf)cancelAnimationFrame(this.raf);this.restorePreview();this.previewBase=null;this.drawOverlay();};
    Engine.prototype.pause = function () {this.playing=false;if(this.raf)cancelAnimationFrame(this.raf);};
    Engine.prototype.play = function (time) {this.stop();this.playing=true;var self=this,start=performance.now()-num(time)*1000;function tick(now){if(!self.frame.isConnected){self.stop();return;}var t=(now-start)/1000;if(t>self.meta.duration){if(self.meta.loop)t=t%self.meta.duration;else{self.stop();if(self.options.onTime)self.options.onTime(self.meta.duration,false);return;}}self.preview(t);if(self.options.onTime)self.options.onTime(t,true);self.raf=requestAnimationFrame(tick);}this.raf=requestAnimationFrame(tick);};
    Engine.prototype.exportSVG = function (mode) {
        this.stop();var root=parse(this.source(mode!=='standard'&&mode!=='optimized'));
        if(mode==='optimized'){var walker=root.ownerDocument.createTreeWalker(root,128),comments=[],n;while((n=walker.nextNode()))comments.push(n);comments.forEach(function(n){n.remove();});Array.from(root.querySelectorAll('title,desc')).forEach(function(n){n.remove();});}
        if(mode==='animated'){
            var self=this;
            Object.keys(this.meta.tracks).forEach(function(id){
                var el=Array.from(root.querySelectorAll('[id]')).find(function(el){return el.id===id;}),fs=self.meta.tracks[id];if(!el||!fs.length)return;
                var frames=JSON.parse(JSON.stringify(fs));
                if(frames[0].time>0)frames.unshift({time:0,values:frames[0].values,easing:frames[0].easing});
                if(frames[frames.length-1].time<self.meta.duration)frames.push({time:self.meta.duration,values:frames[frames.length-1].values,easing:'linear'});
                var times=frames.map(function(f){return f.time/self.meta.duration;}).join(';');
                var spline=frames.slice(0,-1).map(function(f){return {'linear':'0 0 1 1','ease-in':'.42 0 1 1','ease-out':'0 0 .58 1','ease-in-out':'.42 0 .58 1'}[f.easing]||'0 0 1 1';}).join(';');
                var attrs={dur:self.meta.duration+'s',repeatCount:self.meta.loop?'indefinite':'1',fill:'freeze',keyTimes:times,calcMode:'spline',keySplines:spline};
                var original=Array.from(self.svg.querySelectorAll('[id]')).find(function(n){return n.id===id;}),box=self.bounds(original),px=num(el.getAttribute('data-pivot-x'),box.x+box.width/2),py=num(el.getAttribute('data-pivot-y'),box.y+box.height/2);
                // Root-space animation wrappers must sit above the original parent
                // transform. Conjugate that transform for nested components.
                var parentMatrix=original.parentNode===self.svg?self.delta():self.rootMatrix(original.parentNode),parent=el.parentNode;
                var cancel=make(root.ownerDocument,'g',{transform:matrix(parentMatrix.inverse())});parent.insertBefore(cancel,el);
                var move=make(root.ownerDocument,'g'),pivot=make(root.ownerDocument,'g',{transform:'translate('+px+' '+py+')'}),rotate=make(root.ownerDocument,'g'),scale=make(root.ownerDocument,'g'),unpivot=make(root.ownerDocument,'g',{transform:'translate('+(-px)+' '+(-py)+')'}),restore=make(root.ownerDocument,'g',{transform:matrix(parentMatrix)});
                cancel.appendChild(move);move.appendChild(pivot);pivot.appendChild(rotate);rotate.appendChild(scale);scale.appendChild(unpivot);unpivot.appendChild(restore);restore.appendChild(el);
                [['translate',move],['rotate',rotate],['scale',scale]].forEach(function(entry){var type=entry[0],g=entry[1];var vals=frames.map(function(f){var v=f.values;if(type==='translate')return self.constrain(el,'x',v.x)+' '+self.constrain(el,'y',v.y);if(type==='scale')return num(v.scaleX,1)+' '+num(v.scaleY,1);var angle=num(v.rotation),min=el.getAttribute('data-rotation-min'),max=el.getAttribute('data-rotation-max');if(min!==null&&min!=='')angle=Math.max(num(min),angle);if(max!==null&&max!=='')angle=Math.min(num(max),angle);return angle;}).join(';');g.appendChild(make(root.ownerDocument,'animateTransform',Object.assign({},attrs,{attributeName:'transform',type:type,values:vals})));});
                ['opacity','fill','stroke','d'].forEach(function(k){if(frames.every(function(f){return f.values[k]!==undefined;})){el.style.removeProperty(k);el.appendChild(make(root.ownerDocument,'animate',Object.assign({},attrs,{attributeName:k,values:frames.map(function(f){return f.values[k];}).join(';')})));}});
            });
        }
        var bg=root.getAttribute('data-background');if(bg&&bg!=='transparent'){var vb=this.viewBox(),rect=make(root.ownerDocument,'rect',{x:vb[0],y:vb[1],width:vb[2],height:vb[3],fill:bg,'data-canvas-background':'true'});root.insertBefore(rect,root.firstChild);}return serialize(root);
    };
    Engine.prototype.exportSelection = function () {if(!this.selection.length)error('Select elements to export.');var root=parse(this.exportSVG('asset')),selected=this.selection.map(function(el){return el.id;});if(selected.some(function(id){return !id;}))error('Assign IDs before exporting elements.');Array.from(root.children).forEach(function(el){if(['defs','style','metadata','title','desc'].indexOf(el.localName)<0&&!selected.includes(el.id)&&!Array.from(el.querySelectorAll('[id]')).some(function(c){return selected.includes(c.id);}))el.remove();});var self=this;function prune(parent){Array.from(parent.children).forEach(function(el){if(['defs','style','metadata','title','desc'].indexOf(el.localName)>=0||selected.includes(el.id))return;if(Array.from(el.querySelectorAll('[id]')).some(function(c){return selected.includes(c.id);}))prune(el);else el.remove();});}prune(root);var b=this.selectionBounds();root.setAttribute('viewBox',[b.x,b.y,Math.max(1,b.width),Math.max(1,b.height)].join(' '));root.setAttribute('width',Math.max(1,b.width));root.setAttribute('height',Math.max(1,b.height));return serialize(root);};
    Engine.prototype.destroy = function () {this.stop();if(this.paper)this.paper.remove();this.frame.onload=null;};
    global.DavvagSVG = {Engine:Engine,parse:parse,serialize:serialize,validate:validateReferences,NS:NS,make:make};
})(window);
