(function () {
    'use strict';
    function localDate(value, timezone) {
        if (!value) return '';
        try { var parts = new Intl.DateTimeFormat('en-CA', {timeZone: timezone || 'UTC',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(value));var p={};parts.forEach(function(x){p[x.type]=x.value;});return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute; } catch(e) { return ''; }
    }
    function readableLocal(value) { if(!value)return '';try{return new Intl.DateTimeFormat(undefined,{timeZone:'UTC',year:'numeric',month:'long',day:'numeric',hour:'numeric',minute:'2-digit'}).format(new Date(value+'Z'));}catch(e){return value.replace('T',' ');} }
    function escapeCard(value) { return String(value == null ? '' : value).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
    var builderFields=['title','hosts','sender','recipient','heading','message','venue','address','start','end','rsvpDeadline','timezone'];
    function builderBlock(type,text,binding){return {id:'b-'+Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(8)),function(n){return ('0'+n.toString(16)).slice(-2);}).join(''),type:type,text:text||'',binding:binding||'',size:type==='heading'?44:type==='icon'?44:20,align:'center',weight:type==='heading'?'bold':'normal',color:'',spacing:16};}
    function builderPreset(kind){
        var blocks=kind==='blank'?[]:kind==='greeting'?[builderBlock('icon'),builderBlock('heading','A little happiness, just for you'),builderBlock('text','Wishing you a day filled with love, laughter and beautiful moments.'),builderBlock('text','With love,\nYour name')]:[builderBlock('text','','heading'),builderBlock('icon'),builderBlock('heading','','title'),builderBlock('text','','hosts'),builderBlock('divider'),builderBlock('text','','start'),builderBlock('heading','','venue'),builderBlock('text','','address'),builderBlock('text','','message')];
        if(kind==='invitation')blocks[6].size=26;
        return {version:1,kind:kind,blocks:blocks};
    }
    function compileBuilder(builder,codes){
        if(builder.version===2)return window.DavvagCardArt.compile(builder,codes);
        var html='<article class="vb-card"><div class="content">',css='.vb-card{min-height:650px;padding:48px 28px;background:var(--background);color:var(--accent);font-family:var(--font);overflow-wrap:anywhere}.vb-card .content{max-width:620px;margin:auto}.vb-block{white-space:pre-wrap;line-height:1.5;margin:0}.vb-card hr{border:0;border-top:1px solid currentColor}.vb-card .card-cover{max-width:100%;height:auto}.vb-card .ornament{font-size:inherit}';
        builder.blocks.forEach(function(b,i){
            var cls='vb-block vb-b'+i,text=b.binding?'{{'+b.binding+'}}':escapeCard(b.text).replace(/[{}\[\]]/g,function(c){return {'{':'&#123;','}':'&#125;','[':'&#91;',']':'&#93;'}[c];});
            if(b.type==='cover')html+='<div class="'+cls+'">{{cover}}</div>';
            else if(b.type==='icon')html+='<div class="'+cls+' ornament">{{icon}}</div>';
            else if(b.type==='divider')html+='<hr class="'+cls+'">';
            else if(b.type==='spacer')html+='<div class="'+cls+'" aria-hidden="true"></div>';
            else {var tag=b.type==='heading'?'h1':'p';html+='<'+tag+' class="'+cls+'">'+text+'</'+tag+'>';}
            var size=Math.max(10,Math.min(120,parseInt(b.size,10)||20)),spacing=Math.max(0,Math.min(80,parseInt(b.spacing,10)||0)),align=['left','center','right'].indexOf(b.align)>=0?b.align:'center',weight=b.weight==='bold'?'bold':'normal',color=/^#[a-f0-9]{6}$/i.test(b.color)?b.color:'var(--accent)';
            css+='.vb-card .vb-b'+i+'{font-size:'+size+'px;text-align:'+align+';font-weight:'+weight+';color:'+color+';margin:0 0 '+spacing+'px;'+(b.type==='spacer'?'height:'+size+'px;':'')+'}';
        });
        html+='</div></article>';(codes||[]).forEach(function(c){if(['participation','greeting','media'].indexOf(c)>=0)html+='['+c+']';});return {html:html,css:css};
    }
    window.DavvagCardBuilder={preset:builderPreset,compile:compileBuilder,block:builderBlock};
    var cardIcons={sparkle:'✦',heart:'♥',flower:'❀',star:'★',gift:'🎁',music:'♫'};
    function cardImage(value,kind) {
        if(!/^data:image\/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value||'')||value.length>100000)return '';
        return '<img class="card-'+kind+'" src="'+value+'" alt="'+(kind==='cover'?'Invitation image':'Decorative icon')+'">';
    }
    function embeddedFont(d){var f=d&&d.customFont;return d&&d.font==='custom'&&f&&/^dv-[a-f0-9]{24}$/.test(f.family||'')&&/^data:font\/(ttf|otf|woff|woff2);base64,[A-Za-z0-9+/]+={0,2}$/.test(f.data||'')&&f.data.length<=349600?f:null;}
    function cardFontFamily(d){var f=embeddedFont(d);return f?"'"+f.family+"',Georgia,serif":d&&d.font==='sans'?'Arial,sans-serif':d&&d.font==='rounded'?'Trebuchet MS,sans-serif':'Georgia,serif';}
    function cardFontRules(d){var f=embeddedFont(d);if(!f)return '';var format={ttf:'truetype',otf:'opentype',woff:'woff',woff2:'woff2'}[f.format];if(!format)return '';return '@font-face{font-family:"'+f.family+'";src:url("'+f.data+'") format("'+format+'");font-weight:normal;font-style:normal;font-display:swap}';}
    function cardDocument(template, fields, design, live) {
        if(!template||!template.html)return '';
        design=design||{};
        var html=String(template.html),css=String(template.css||'');
        var vector=template.builder&&template.builder.version===2;
        if(vector){try{var art=window.DavvagCardArt.compile(template.builder,['participation','greeting','media'].filter(function(c){return html.indexOf('['+c+']')>=0;}),fields);html=art.html;css=art.css;}catch(e){return '<!doctype html><p>'+escapeCard(e.message)+'</p>';}}
        var markup=(html.match(/<[^>]*>/g)||[]).join('');
        if((!vector&&/<\s*svg\b/i.test(html))||/<\s*(script|iframe|object|embed|link|meta|base|form|input|button|a|math|style|html|head|body|img)\b/i.test(html)||/\son[a-z]+\s*=/i.test(markup)||/[<\\]|\/\*|@import\b|url\s*\(|expression\s*\(/i.test(css))return '<!doctype html><p>This design needs valid card HTML and self-contained CSS before it can be previewed.</p>';
        var backgroundImage=cardImage(design.backgroundImage,'background');
        var cover=cardImage(design.cover,'cover'),icon=cardImage(design.iconImage,'icon')||escapeCard(cardIcons[design.icon]||'✦');
        if(!template.builder&&!/class="vb-card"/.test(html)){if(html.indexOf('{{cover}}')<0&&cover)html=cover+html;if(html.indexOf('{{icon}}')<0){if(/class="ornament"/.test(html))html=html.replace(/(<div class="ornament">)[\s\S]*?(<\/div>)/,'$1{{icon}}$2');else html='<div class="ornament" style="text-align:center;padding:16px;color:var(--accent)">{{icon}}</div>'+html;}}
        if(fields.personalizedGreeting){
            var bindings=JSON.stringify(template.builder||{}),note='';
            ['recipient','message','sender'].forEach(function(key){if(html.indexOf('{{'+key+'}}')<0&&bindings.indexOf('"binding":"'+key+'"')<0&&fields[key])note+='<p>'+escapeCard(fields[key]).replace(/[{}]/g,function(c){return c==='{'?'&#123;':'&#125;';})+'</p>';});
            if(note)html+='<section class="card-personalization" aria-label="Personal greeting">'+note+'</section>';
        }
        html=html.replace(/\{\{\s*([A-Za-z]+)\s*\}\}/g,function(_,key){return key==='cover'?cover:key==='icon'?icon:['joinUrl','joiningInstructions'].indexOf(key)>=0?'':escapeCard(fields[key]||'');});
        var activities={media:['Share the day','Photo and video sharing'],greeting:['Leave a little love','Guest greetings and memories'],participation:['Save your place','Participation / RSVP']};
        html=html.replace(/\[(media|greeting|participation)\]/g,function(_,key){return live?'':'<section class="card-activity"><strong>'+activities[key][0]+'</strong><p>'+activities[key][1]+' · live on your invitation</p></section>';});
        var accent=/^#[a-f0-9]{6}$/i.test(design.accent)?design.accent:'#264b42',background=/^#[a-f0-9]{6}$/i.test(design.background)?design.background:'#f4f9f6';
        var font=cardFontFamily(design);
        var motion=['float','fade','pulse','none'].indexOf(design.animation)>=0?design.animation:'float',layout=['classic','poster','frame'].indexOf(design.layout)>=0?design.layout:'classic';
        var extras='.card-personalization{max-width:620px;margin:24px auto;padding:24px;white-space:pre-wrap;overflow-wrap:anywhere;text-align:center;line-height:1.6}.card-cover{display:block;width:100%;max-height:260px;object-fit:cover;border-radius:18px;margin:0 auto 24px}.card-icon{width:64px;height:64px;object-fit:contain;vertical-align:middle}.card-activity{margin:16px;padding:22px;border:1px solid currentColor;border-radius:16px;color:var(--accent);font-family:var(--font)}.card-activity p{font:14px/1.6 Arial,sans-serif}.layout-frame .content{border:1px solid currentColor;padding:32px;max-width:100%}.layout-poster .content{text-align:left}.layout-poster h1{font-family:Arial,sans-serif;font-weight:800;font-size:52px}.motion-float .vb-card .ornament{animation:cardFloat 6s ease-in-out infinite alternate}.motion-none *{animation:none!important}.motion-fade .halo{animation:none}.motion-fade .content{animation:cardFade 1.2s ease both}.motion-pulse .ornament{animation:cardPulse 3s ease-in-out infinite}.motion-pulse .halo{animation:none}@keyframes cardFloat{to{transform:translateY(-10px)}}@keyframes cardFade{from{opacity:0}to{opacity:1}}@keyframes cardPulse{50%{transform:scale(1.12)}}';
        if(backgroundImage){
            extras+='.card-page{position:relative;isolation:isolate;min-height:100vh}.card-background-layer{position:absolute;inset:0;overflow:hidden;z-index:-1;pointer-events:none}.card-background{display:block;width:100%;height:100%;object-fit:cover}.card-background-layer::after{content:"";position:absolute;inset:0;background:var(--background);opacity:.55}.card-page .card,.card-page .vb-card{background:transparent}.card-page .card-activity{background:transparent}';
            html='<div class="card-page"><div class="card-background-layer" aria-hidden="true">'+backgroundImage+'</div>'+html+'</div>';
        }
        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; script-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;; img-src data:; connect-src &#39;none&#39;; font-src data:; form-action &#39;none&#39;; base-uri &#39;none&#39;"><style>'+cardFontRules(design)+':root{--accent:'+accent+';--background:'+background+';--font:'+font+'}html,body{margin:0;background:var(--background);color:var(--accent);font-family:var(--font)}'+css+extras+'\n@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}</style></head><body class="motion-'+motion+' layout-'+layout+'">'+html+'</body></html>';
    }
    window.DavvagEventCards={localDate:localDate,readableLocal:readableLocal,document:cardDocument,fontFamily:cardFontFamily};
    window.DavvagEventsUI = function (exports, screen) {
        var router, vm, timer, stream, detector, disposed = false, modalReturnFocus, planReturnFocus, templateReturnFocus, guestReturnFocus;
        var loadedFonts=Object.create(null),inviteReturnFocus=null,shareReturnFocus=null,inviteOperations=Object.create(null);
        var artCleanup=null, libraryPicker=null;
        var publicScreen = ['invitation', 'wall', 'upload', 'tickets'].indexOf(screen) >= 0;
        var query = new URLSearchParams((location.hash.split('?')[1] || ''));
        var eventId = query.get('eventId') || '';
        var data = {
            editorStep: 'details', pickerDates: {start:'',end:'',rsvpDeadline:''}, timezones: [], templateForm: {id:null,version:0,name:'',thumbnail:'',occasion:'all',html:'',css:'',active:true,design:{accent:'#264b42',background:'#f4f9f6',font:'serif'}}, templateBuilderOpen:false, templateSearch:'', templateFilter:'all', previewWidth:'phone', pendingTemplate:null, wallet:{available:false,balance:null,owned:[]}, walletLoaded:false, designerCodes:['participation','greeting','media'], imageBusy:false,
            libraryLoading:false, notificationRows: [], notificationOffset: null, screen: screen, eventId: eventId, publicScreen: publicScreen, loading: true, busy: false, error: '', notice: '', session: null,
            usedTemplates: [], events: [], nextOffset: null, event: null, form: {}, templates: [], partyForm: { names: '', email: '', whatsapp: '', group: '', vip: false, plusOnes: 0, emailConsent: false },
            welcomeFeatures:[
                {icon:'◇',title:'Create events',text:'Plan in-person or online occasions, from birthdays and weddings to business gatherings.'},
                {icon:'♡',title:'Send personal greetings',text:'Create one beautiful greeting and add a personal message for each recipient.'},
                {icon:'✦',title:'Design your invitations',text:'Choose a template or create your own card with images, colours, lettering and editable artwork.'},
                {icon:'↗',title:'Invite your people',text:'Send email invitations, copy stable private links, or share a link through WhatsApp.'},
                {icon:'✓',title:'Manage guests and RSVPs',text:'Keep guest lists, record responses and import guests from CSV or Excel.'},
                {icon:'▦',title:'Arrange the seating',text:'Build table and row plans, group guests and give everyone a place.'},
                {icon:'▤',title:'Offer tickets',text:'Manage free or paid admission and ticket options for your event.'},
                {icon:'⌁',title:'Welcome guests at check-in',text:'Use QR codes, attendance records and seat lookup to make arrival easier.'},
                {icon:'❀',title:'Collect memories',text:'Let guests leave wishes on a live memory wall and share photos or videos with connected storage.'},
                {icon:'↗',title:'Keep track of your occasion',text:'See responses, attendance and delivery reports from your event workspace.'}
            ],contentFilter:'all', access:null, pendingFeature:null, joinDetails:null, hostSearch:'', hostProfiles:[], occasions: [], adminSettings: null, customOccasions: [], newOccasion: '',
            systemFonts:[],fontBusy:false,pendingSystemFont:null,systemFontName:'',
            designerMode:'visual',selectedBlockId:'',dragBlockId:'',designHistory:[],designRedo:[],builderFields:builderFields,showCardPreview:false,
            artSelection:[],artZoom:0.4,artSnap:true,artTool:'select',artBounds:null,artDragging:false,artImportBusy:false,
            inviteModal:'',inviteSearch:'',inviteErrors:{},inviteQueued:{},batchResult:null,batchProgress:0,batchTotal:0,shareOpen:false,shareTitle:'',shareHelp:'',guestSearch:'',guestModal:'',importReading:false,importFileName:'',guestAdmissions:[],party: null, selectedParty: '', csv: '', duplicatePolicy: 'reject', importPreview: null, link: '', qr: '',
            tables: [], assignments: [], guests: [], layoutRevision: 0, revision: 0, zoom: 1, planExpanded: false, dragPlanBox: '',
            sections: [], groupRules: [], activeSection: '', selectedTableId: '', nextTableNumber: 1, seatingView: 'map', seatingModal: '', seatingRemoval:null, confirmSeatingDelete: false, groupGuestSearch: '',
            tableForm: { tableId:null,number:1,count:1,label:'',shape:'round',capacity:8,sectionId:'',x:240,y:240,rotation:0,vip:false,accessibleText:'',releaseOccupied:false,seatStart:1,seatPrefix:'',operation:'' },
            rowForm: {rows:4,seatsPerRow:10,firstRow:'A',startNumber:1,numbering:'perRow',sectionId:'',accessible:false,operation:''},
            sectionForm: {id:null,label:'',color:'#54866a',moveToUnsectioned:false},
            groupForm: {id:null,originalLabel:'',label:'',color:'#53765e',sectionId:'',keepTogether:true,guestIds:[]},
            assignForm: { guestId: '', seatId: '', locked: false, unlock: false }, autoPlan: null, allowSplit: false, guestFilter: '', groupFilter: '', vipOnly: false,
            recipientForm:{recipientId:'',name:'',email:'',emailConsent:false,useMainMessage:true,message:''},greetingPreviewId:'',greetings: [], greetingForm: { displayName: '', message: '', anonymous: false }, wallOffset: 0, wallNext: null, wallState: '', presentation: false,
            media: [], drive: null, files: [], uploadForm: { uploader: '', consent: false },
            ticketTypes: [], orders: [], ticketForm: { name: '', price: 0, currency: '', capacity: 100, limit: 6, start: '', end: '' },
            checkoutForm: { typeId: '', names: '', email: '', emailConsent: false }, order: null, admission: null, scan: '', scanResult: null, attendees: [], search: '', overrideReason: '',
            report: null, reportSearch: '', reportOpenFilter: 'all', memberForm: { profileId: '', role: 'manager', grants: ['edit', 'guests', 'seating', 'moderate', 'reports'] }, setupText: '', operation: randomKey(),
            tabs: ['dashboard', 'editor', 'template-designer', 'guests', 'seating', 'greetings', 'media', 'ticketing', 'checkin', 'reports', 'settings']
        };
        exports.vue = {
            data: data,
            computed: {
                reportRecipients: reportRecipients,
                reportEmailMetrics: function(){return [{key:'total',label:'Total emails'},{key:'queued',label:'Queued / retrying'},{key:'processing',label:'Sending / deferred'},{key:'pending_review',label:'Pending review'},{key:'sent',label:'Sent (provider accepted)'},{key:'delivered',label:'Delivered'},{key:'bounced',label:'Bounced'},{key:'complaint',label:'Complaints'},{key:'failed',label:'Failed / rejected'},{key:'blocked',label:'Blocked'},{key:'suppressed',label:'Suppressed'},{key:'cancelled',label:'Cancelled'},{key:'expired',label:'Expired'},{key:'uncertain',label:'Uncertain'},{key:'unavailable',label:'Status unavailable'}];},
                profileRequired:function(){return !!(data.session&&data.session.identityError&&data.session.identityError.code==='PROFILE_REQUIRED');},
                inviteCards:inviteCards,
                filteredInvites:function(){var q=data.inviteSearch.trim().toLowerCase();return inviteCards().filter(function(r){return !q||[r.name,r.email,inviteDeliveryLabel(r.delivery)].join(' ').toLowerCase().indexOf(q)>=0;});},
                readyInvites:readyInvites,
                canSendInvites:canSendInvites,
                greetingRecipients:function(){return data.event&&data.event.greetingRecipients||[];},
                recipientCardDocument:function(){var r=(data.event&&data.event.greetingRecipients||[]).filter(function(r){return r.id===data.greetingPreviewId;})[0];return r?greetingCard(r):'';},
                assignmentSeat:assignmentSeat,
                guestCards:guestCards,
                filteredGuestCards:function(){var q=data.guestSearch.trim().toLowerCase();return guestCards().filter(function(card){return !q||card.search.indexOf(q)>=0;});},
                visibleEvents:function(){return data.events.filter(function(e){return data.contentFilter==='all'||(e.contentType||'event')===data.contentFilter;});},
                isGreeting:function(){return data.form.contentType==='greeting';},
                visibleTabs:function(){return data.tabs.filter(function(tab){return !(data.form.contentType==='greeting'&&['guests','seating','greetings','media','ticketing','checkin'].indexOf(tab)>=0)&&!(data.form.attendanceMode==='online'&&tab==='seating');});},
                builderIcon:function(){return cardIcons[data.templateForm.design.icon]||'\u2726';},
                selectedBlock:function(){return data.templateForm.builder&&data.templateForm.builder.version===1&&data.templateForm.builder.blocks.filter(function(b){return b.id===data.selectedBlockId;})[0]||null;},
                isArt:function(){return !!(data.templateForm.builder&&data.templateForm.builder.version===2);},
                artLayers:function(){return data.templateForm.builder&&data.templateForm.builder.version===2?window.DavvagCardArt.flatten(data.templateForm.builder.nodes):[];},
                artPrimary:function(){return artSelected()[0]||null;},
                artMarkup:function(){if(!data.templateForm.builder||data.templateForm.builder.version!==2)return '';try{return window.DavvagCardArt.render(data.templateForm.builder,true,designerFields());}catch(e){return '';}},
                artError:function(){if(!data.templateForm.builder||data.templateForm.builder.version!==2)return '';try{window.DavvagCardArt.normalise(data.templateForm.builder);return '';}catch(e){return e.message;}},
                artPaintMode:function(){var n=artSelected()[0];return !n?'none':n.props.fill==='none'?'none':artGradient(n)?artGradient(n).tag==='linearGradient'?'linear':'radial':'solid';},
                artGradient:function(){return artGradient(artSelected()[0]);},
                artGradientStops:function(){var g=artGradient(artSelected()[0]);return g?g.children.filter(function(n){return n.tag==='stop';}):[];},
                artPrimaryLocked:function(){return artLocked(artSelected()[0]);},
                builderCanvasStyle:function(){var d=data.templateForm.design;return {backgroundColor:d.background,color:d.accent,fontFamily:cardFontFamily(d),backgroundImage:d.backgroundImage?'linear-gradient('+d.background+'cc,'+d.background+'cc),url('+d.backgroundImage+')':''};},
                canAdmin: function(){return !!(data.session&&data.session.actor&&data.session.actor.admin);},
                filteredTemplates: function(){return personalTemplates().filter(function(t){return (!data.templateSearch||(t.name||'').toLowerCase().indexOf(data.templateSearch.toLowerCase())>=0)&&(data.templateFilter==='all'||(data.templateFilter==='free'?!(t.priceCredits>0):t.priceCredits>0));});},
                canManageTemplates: function(){return !!(data.session&&data.session.actor);},
                canPublishTemplate: function(){return !!(data.session&&data.session.actor&&!data.templateForm.privateOnly&&!data.templateForm.sourceTemplateId);},
                hasEventWorkspace: function(){return !publicScreen&&!!data.event&&data.event.role==='owner';},
                matchingTemplates: function () { return data.templates.filter(function(t){return t.active!==false&&(!t.custom||t.occasion==='all'||t.occasion===data.form.occasion);}); },
                selectedTemplate: function () { return selectedTemplate(); },
                cardDocument: function () { return cardDocument(selectedTemplate(),cardFields(),data.form.design||{},publicScreen||data.form.contentType==='greeting'); },
                publicCardStyle: function () {
                    var t=selectedTemplate(),c=t&&t.builder&&t.builder.version===2&&t.builder.canvas,w=c&&Number(c.width),h=c&&Number(c.height);
                    // The published SVG scales with its width. Match that ratio so the
                    // complete canvas flows in the page instead of scrolling in a 720px frame.
                    return c&&isFinite(w)&&isFinite(h)&&w>=200&&w<=4000&&h>=200&&h<=4000&&w%1===0&&h%1===0?{height:'auto',aspectRatio:w+' / '+h}:{};
                },
                purchasePreviewDocument: function(){return data.pendingTemplate?(screen==='editor'?cardDocument(data.pendingTemplate,cardFields(),data.pendingTemplate.design):templateThumbnail(data.pendingTemplate)):'';},
                adminCardDocument: function () { return cardDocument(editableTemplate(),designerFields(),data.templateForm.design||{}); },
                unassigned: function () { return data.guests.filter(function (g) { return g.rsvp === 'Attending' && !data.assignments.some(function (a) { return a.guestId === g.id; }) && (!data.guestFilter || g.name.toLowerCase().indexOf(data.guestFilter.toLowerCase()) >= 0) && (!data.groupFilter || g.group.toLowerCase() === data.groupFilter.toLowerCase()) && (!data.vipOnly || g.vip); }); },
                seatOptions: function () { var out = []; data.tables.forEach(function (t) { t.seats.forEach(function (s) { out.push({ id: s.id, label: t.label + ' / ' + s.label + (s.accessible ? ' · accessible' : '') }); }); }); return out; },
                visibleTables: function(){return visibleTables();},
                selectedTable: function(){return data.tables.filter(function(t){return t.id===data.selectedTableId;})[0]||null;},
                seatingTotals: function(){var count=0,rows=0;data.tables.forEach(function(t){count+=t.seats.length;if(t.shape==='theatre')rows++;});return {tables:data.tables.length-rows,rows:rows,seats:count,assigned:data.assignments.length,available:count-data.assignments.length};},
                guestGroups: function(){return guestGroups();},
                groupCandidates: function(){return data.guests.filter(function(g){return !data.groupGuestSearch||g.name.toLowerCase().indexOf(data.groupGuestSearch.toLowerCase())>=0;});},
                sectionAreas: function(){return sectionAreas();},
                planBox: function(){return data.dragPlanBox||planBox();},
                availableSeatOptions: function(){var out=[],g=data.guests.filter(function(g){return g.id===data.assignForm.guestId;})[0];data.tables.forEach(function(t){t.seats.forEach(function(seat){var a=seatAssignment(seat.id);out.push({id:seat.id,label:(sectionName(t.sectionId)?sectionName(t.sectionId)+' ? ':'')+tableTitle(t)+' ? Seat '+seat.label+(seat.accessible?' ? accessible':'')+(a&&a.guestId!==data.assignForm.guestId?' ? occupied':''),disabled:!!(a&&a.guestId!==data.assignForm.guestId)||!!(g&&g.accessible&&!seat.accessible)});});});return out;},
                invitationStyle: function () {
                    var d = data.form.design || {}, accent = d.accent || '#264b42', background = d.background || '#f4f9f6';
                    var font = cardFontFamily(d);
                    return {
                        '--de-accent': accent, '--de-bg': background, '--de-surface': background,
                        '--de-ink': accent, '--de-muted': accent, '--de-on-primary': background, '--de-font': font,
                        '--de-line': 'color-mix(in srgb, var(--de-ink) 22%, var(--de-bg))',
                        '--de-tint': 'color-mix(in srgb, var(--de-accent) 10%, var(--de-bg))',
                        '--de-hover': 'color-mix(in srgb, var(--de-accent) 16%, var(--de-bg))',
                        '--de-primary-hover': 'color-mix(in srgb, var(--de-accent) 88%, var(--de-ink))',
                        backgroundColor: background, fontFamily: font
                    };
                },
                title: function () { return screen === 'template-editor' ? (data.templateForm.id?'Edit your card':'Create your card') : screen === 'admin-settings' ? 'Admin settings' : screen === 'template-designer' ? 'Make every invitation feel personal.' : screen === 'seating' ? 'Arrange a place for everyone.' : screen === 'dashboard' ? 'Make room for a great occasion.' : screen === 'editor' ? (data.editorStep === 'details' ? (data.form.contentType==='greeting'?'Create a personal greeting.':'Tell us about your event.') : data.editorStep === 'design' ? 'Choose your invitation.' : 'Ready to invite everyone?') : screen.charAt(0).toUpperCase() + screen.slice(1); }
            },
            methods: { exportEngagement: exportEngagement, reportEmailLabel: reportEmailLabel, refreshNotifications: function(){loadNotifications(0);}, moreNotifications: function(){loadNotifications(data.notificationOffset);},
                editGreetingRecipient:editGreetingRecipient,saveGreetingRecipient:saveGreetingRecipient,removeGreetingRecipient:removeGreetingRecipient,greetingRecipientLink:greetingRecipientLink,queueGreeting:queueGreeting,downloadGreetingRecipient:downloadGreetingRecipient,
                previewGreetingRecipient:previewInvite,openInvite:openInvite,previewInvite:previewInvite,closeInviteModal:closeInviteModal,inviteModalKeys:inviteModalKeys,openSendAll:openSendAll,sendAllInvites:sendAllInvites,inviteDeliveryLabel:inviteDeliveryLabel,invitePrivateLink:invitePrivateLink,sendInviteCard:sendInviteCard,closeShare:closeShare,shareKeys:shareKeys,
                requestTableRemoval:requestTableRemoval,requestSeatRemoval:requestSeatRemoval,confirmSeatingRemoval:confirmSeatingRemoval,removeAssignmentSeat:function(){var selected=assignmentSeat();if(selected)requestSeatRemoval(selected.table,selected.seat);},
                openGuest:openGuest,openGuestImport:openGuestImport,openGuestResponse:openGuestResponse,closeGuestModal:closeGuestModal,guestModalKeys:guestModalKeys,downloadGuestTemplate:downloadGuestTemplate,
                changeContent:changeContent,changeAttendance:changeAttendance,changeAdmission:changeAdmission,featureAllowed:featureAllowed,showFeature:showFeature,closeFeature:closeFeature,confirmFeature:confirmFeature,featureKeys:featureKeys,refreshAccess:refreshAccess,saveAccess:function(){return saveAdminSettings('access');},searchHosts:searchHosts,saveHostTier:saveHostTier,joinEvent:joinEvent,downloadOccasion:downloadOccasion,
                startArtCanvas:startArtCanvas,artExample:artExample,artAdd:artAdd,artSelect:artSelect,artPointerDown:artPointerDown,artResize:function(e){artTransformPointer(e,'resize');},artRotate:function(e){artTransformPointer(e,'rotate');},artSetProp:artSetProp,artToggleTextBox:artToggleTextBox,artRemove:artRemove,artDuplicate:artDuplicate,artOrder:artOrder,artGroup:artGroup,artUngroup:artUngroup,artAlign:artAlign,artSetPaint:artSetPaint,artSetGradient:artSetGradient,artGradientDirection:artGradientDirection,artValue:artValue,artImport:artImport,artAddImage:artAddImage,artFit:artFit,artRefresh:artRefresh,artPrepare:artPrepare,artKeys:artKeys,artExportSvg:artExportSvg,artToggle:artToggle,artExpandSymbol:artExpandSymbol,artDoubleClick:function(){var el=document.getElementById('de-art-text');if(el)el.focus();},
                chooseLibraryImage:chooseLibraryImage,uploadCardFont:uploadCardFont,selectCardFont:selectCardFont,removeCardFont:removeCardFont,saveSystemFont:saveSystemFont,toggleSystemFont:toggleSystemFont,
                addCardBlock:addCardBlock,selectCardBlock:function(b){data.selectedBlockId=b.id;},removeCardBlock:removeCardBlock,moveCardBlock:moveCardBlock,duplicateCardBlock:duplicateCardBlock,blockText:blockText,blockStyle:blockStyle,editBlockText:editBlockText,rememberDesign:rememberDesign,undoDesign:undoDesign,redoDesign:redoDesign,applyCardPreset:applyCardPreset,convertToVisual:convertToVisual,enterHtmlMode:enterHtmlMode,exportCard:exportCard,dragCardBlock:dragCardBlock,dropCardBlock:dropCardBlock,blockLabel:blockLabel,
                saveGoogleSettings: function(){return saveAdminSettings('google');}, saveOccasions: function(){if(data.newOccasion.trim()&&!addOccasion())return Promise.resolve();return saveAdminSettings('occasions');}, addOccasion: addOccasion, occasionName: occasionName,
                previewTemplate:previewTemplate, closeTemplatePreview:closeTemplatePreview, applyPreviewTemplate:applyPreviewTemplate, previewKeys:previewKeys, templateImage:templateImage, inspectTemplate:openTemplateEditor, newVisualTemplate:newVisualTemplate, buildVisualTemplate:buildVisualTemplate, updateDesignerCodes:updateDesignerCodes, uploadCardImage:uploadCardImage, clearCardImage:clearCardImage, templatePrice:templatePrice, isTemplateLocked:isTemplateLocked, unlockTemplate:unlockTemplate, useDesignerTemplate:useDesignerTemplate, scrollToActivity:scrollToActivity,
                beginAuth:beginAuth,navigate: navigate, refresh: refresh, create: create, saveEvent: saveEvent, transition: transition, chooseTemplate: chooseTemplate, continueToDesign: continueToDesign, reviewInvitation: reviewInvitation, changeTimezone: changeTimezone, templateThumbnail: templateThumbnail, openTemplateEditor: openTemplateEditor, saveTemplate: saveTemplate,
                addAgenda: function () { data.form.agenda.push({ id: randomKey(), title: '', time: '', description: '' }); },
                removeAgenda: function (i) { data.form.agenda.splice(i, 1); }, moveSection: moveSection,
                toggleSection: function(name) { var a=data.form.design.sections, i=a.indexOf(name); if(i<0)a.push(name);else a.splice(i,1); },
                addParty: addParty, selectParty: selectParty, respondParty: respondParty, rotateLink: rotateLink, revokeLink: revokeLink, sendInvite: sendInvite,
                previewImport: previewImport, applyImport: applyImport, exportCsv: exportCsv, readCsv: readCsv,
                openTable: openTable, openRows: openRows, openSection: openSection, openGroup: openGroup, closeSeatingModal: closeSeatingModal, saveRows: saveRows, saveSection: saveSection, saveGroup: saveGroup, deleteSection: deleteSection, deleteGroup: deleteGroup, selectSection: selectSection, selectTable: selectTable, openAssignment: openAssignment, releaseSeat: releaseSeat, seatPoint: seatPoint, seatAssignment: seatAssignment, seatColour: seatColour, tableTitle: tableTitle, sectionName: sectionName, selectedCount: selectedCount, groupMemberCount: groupMemberCount, selectVisibleGroupMembers: selectVisibleGroupMembers, shapeName: shapeName, rowWidth: rowWidth, saveTable: saveTable, editTable: editTable, deleteTable: deleteTable, assign: assign, previewAuto: previewAuto, applyAuto: applyAuto,
                fitPlan: fitPlan, centerPlan: centerPlan, togglePlanExpanded: togglePlanExpanded, seatName: seatName, tableDrag: tableDrag, dragGuest: dragGuest, dropGuest: dropGuest, printPlan: function () { data.seatingView='list';setTimeout(function(){window.print();},50); },
                moderate: moderate, submitGreeting: submitGreeting, wallPage: wallPage, togglePresentation: function () { data.presentation = !data.presentation; },
                connectDrive: connectDrive, disconnectDrive: disconnectDrive, chooseFiles: chooseFiles, uploadFiles: uploadFiles, cancelUpload: cancelUpload,
                editType:function(t){data.ticketForm=clone(t);data.ticketForm.typeId=t.id;},saveType: saveType, checkout: checkout, displayTickets: displayTickets, refund: refund, scanCode: scanCode, camera: camera, stopCamera: stopCamera,
                findAttendees: findAttendees, manualCheckin: manualCheckin, issueAdmission: issueAdmission, reverseCheckin: reverseCheckin,
                saveMember: saveMember, removeMember: removeMember, retryJob: retryJob, deleteEvent: deleteEvent, preview: preview, showShare: showShare,
                exchange: exchange, unlock: unlock, respond: respond, addPlusOne: addPlusOne, lookupSeat: lookupSeat, calendar: calendar,
                showQr: showQr, copyLink: copyLink, money: money, date: date, hasSection: hasSection,
                statusClass: function (s) { return 'de-pill de-status-' + String(s || '').toLowerCase(); },
                disabledTab: function (tab) { if (!data.event) return false; var role = data.event.role; return role === 'checkin' ? ['dashboard', 'checkin'].indexOf(tab) < 0 : role === 'moderator' ? ['dashboard', 'greetings'].indexOf(tab) < 0 : false; }
            },
            watch:{'templateForm.design.customFont':function(f){registerFont(f).catch(function(e){data.error=errorMessage(e);});},'form.design.customFont':function(f){registerFont(f).catch(function(e){data.error=errorMessage(e);});}},
            onReady: function (app) { vm = app; router = exports.getShellComponent('soss-routes'); bootstrap(); },
            beforeDestroy: function () { disposed = true;if(libraryPicker)libraryPicker.close(true);if(artCleanup)artCleanup(); clearTimeout(timer); stopCamera();if(document.fonts&&document.fonts.delete)Object.keys(loadedFonts).forEach(function(k){document.fonts.delete(loadedFonts[k]);}); document.removeEventListener('visibilitychange', visibility);document.removeEventListener('keydown',modalKeys);document.removeEventListener('keydown',planKeys); }
        };
        exports.onReady = function () {
        var id = "davvag-events-common-css", href = "components/davvag-events/event-style/file/events.css?v=1.10.5";
        var link = document.getElementById(id);
        if (!link) {
            link = document.createElement("link"); link.id = id; link.rel = "stylesheet";
            link.href = href; document.head.appendChild(link);
        } else if (link.getAttribute("href") !== href) { link.href = href; }
    };
        function randomKey() { var bytes = new Uint8Array(16); crypto.getRandomValues(bytes); return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
        function clone(v) { return JSON.parse(JSON.stringify(v)); }
        function errorMessage(e) {
            var r=e&&(e.responseJSON||e);if(r&&r.result&&r.result.message)return r.result.message;if(r&&r.message)return r.message;
            var body=e&&typeof e.responseText==='string'?e.responseText.slice(0,200000):'';
            if(/Allowed memory size of \d+ bytes exhausted/i.test(body))return 'The server ran out of memory. Ask your administrator to check the Events database procedures and PHP error log.';
            if(/(?:<b>\s*(?:Deprecated|Warning|Fatal error)\s*<\/b>|PHP (?:Warning|Fatal error|Deprecated):)/i.test(body))return 'The server returned PHP errors instead of valid JSON. Check the event list before retrying; your changes may already be saved. Ask your administrator to check the PHP error log.';
            return 'The request failed. Check your connection and retry.';
        }
        function call(service, method, input) {
            var api = exports.getComponent(service); input = input || {}; if (eventId && !input.eventId) input.eventId = eventId; if (data.session) input.csrf = data.session.csrf;
            return new Promise(function (resolve, reject) { if (!api || !api.services || !api.services[method]) { reject(new Error('The event service did not load. Refresh this page.')); return; } api.services[method](input).then(function (r) { if (r.success) resolve(r.result); else reject(r); }).error(reject); });
        }
        function work(promise, done) { data.busy = true; data.error = ''; data.notice = ''; return promise.then(function (r) { return Promise.resolve(done?done(r):null).then(function(){return r;}); }).catch(function (e) { data.error = errorMessage(e); }).then(function (r) { data.busy = false; return r; }); }
        function eventMail(service,method,input){return call(service,method,input).catch(function(e){if(!e||!e.result||e.result.code!=='RESEND_REQUIRED')throw e;var reason=window.prompt('A previous logical send exists and may already have been submitted. Enter the reason for an additional message; the active personal link will be reused.','');if(!reason)throw new Error('Resend cancelled.');input.resend=true;input.acknowledgePriorSubmission=true;input.resendReason=reason;return call(service,method,input);});}
        function loadNotifications(offset){return work(call('events','Notifications',{offset:offset||0}),function(r){data.notificationRows=offset?data.notificationRows.concat(r.rows):r.rows;data.notificationOffset=r.nextOffset;});}
        function refresh() { return !publicScreen && (!data.session || !data.session.actor) ? bootstrap() : load(); }
        function bootstrap() {
            data.loading = true; data.error = '';
            return call('events', 'Session').then(function (s) { data.session = s;data.access=s.hostAccess||null; data.templates = s.templates; data.systemFonts=s.fonts||[]; data.occasions=s.occasions||[{id:'wedding',label:'Wedding',active:true},{id:'birthday',label:'Birthday',active:true},{id:'business',label:'Business party',active:true},{id:'corporate',label:'Corporate gathering',active:true},{id:'ticketed',label:'Ticketed event',active:true}]; if (!publicScreen && !s.actor) { data.error = s.identityError&&s.identityError.code==='PROFILE_REQUIRED'?s.identityError.message:''; data.loading = false; return; }
                if(screen==='template-editor')return loadWallet().then(load);if(!publicScreen&&['editor','template-designer'].indexOf(screen)>=0)loadWallet(); if (query.get('credential')) return exchange(query.get('credential')).then(load); return load();
            }).catch(function (e) { data.error = errorMessage(e); data.loading = false; });
            document.addEventListener('visibilitychange', visibility);
        }
        function visibility() { clearTimeout(timer); if (!document.hidden && (screen === 'wall' || screen === 'invitation')) pollWall(); }
        function beginAuth(mode){var route=location.pathname+'#/app/davvag-events/';try{sessionStorage.setItem('davvag_events_auth_return',route);}catch(e){}location.hash='#/app/userapp/login'+(mode==='register'?'?mode=register':'');}
        function navigate(tab, id) { var targetId = typeof id === 'string' ? id : eventId; var tail = tab + (targetId ? '?eventId=' + encodeURIComponent(targetId) : ''); if (router && router.appNavigate) router.appNavigate('../' + tail); else location.hash = '#/app/davvag-events/' + tail; }
        function load() {
            data.loading = true; data.error = '';
            var promise;
            if (publicScreen) promise = loadPublic();
            else if(screen==='template-editor'){
                data.event=null;var templateId=query.get('templateId'),version=Number(query.get('templateVersion'));
                var candidates=data.templates.concat(data.usedTemplates),template=templateId?candidates.filter(function(t){return t.id===templateId&&(!version||t.version===version);})[0]:null;
                if(templateId&&!template){data.templateBuilderOpen=false;promise=Promise.reject(new Error('This template is unavailable. Open it from My templates again.'));}
                else {openTemplateEditor(template);if(!template)startCardPreset('invitation');promise=Promise.resolve();}
            }
            else if(screen === 'admin-settings'){data.event=null;data.adminSettings=null;if(!data.session.actor.admin)promise=Promise.reject(new Error('Only system administrators can change Events admin settings.'));else promise=call('events','AdminSettings').then(applyAdminSettings);}
            else if (screen === 'dashboard' && !eventId) { data.event=null; promise = listEvents(0); }
            else if(screen === 'template-designer'&&!eventId){data.event=null;data.templateBuilderOpen=false;data.loading=false;return Promise.resolve();}
            else if (!eventId && screen === 'editor') { initializeEventForm(data.templates[0]);applyRequestedTemplate(); data.loading = false; return Promise.resolve(); }
            else if (!eventId) { promise = listEvents(0); data.notice = 'Choose an event to continue.'; }
            else { data.event=null;data.form={};promise = call('events', 'Event').then(function (e) { data.inviteQueued={};data.event = e; data.revision = e.revision; data.form = clone(e.draft || {});if(data.form.design)data.form.design=normalDesign(data.form.design); if(screen === 'editor'){hydrateDates();applyRequestedTemplate();} data.orders = e.orders || []; if(screen==='template-designer'){data.templateBuilderOpen=false;return;} if (screen === 'editor') {data.editorStep='review';return;} if(data.form.contentType==='greeting'&&['guests','seating','greetings','media','ticketing','checkin'].indexOf(screen)>=0){data.error='Standalone greetings have no event activities.';return;}if(data.form.attendanceMode==='online'&&screen==='seating'){data.error='Online events do not use seating.';return;}if (screen === 'guests') return loadGuests(); if (screen === 'seating') return loadPlan(); if (screen === 'greetings') return loadModeration(); if (screen === 'media') return loadMedia(); if (screen === 'ticketing') { data.ticketTypes = e.ticketTypes || []; data.ticketForm.start = new Date().toISOString().replace(/\.\d+Z$/, 'Z'); data.ticketForm.end = e.draft.end; } if (screen === 'checkin') return findAttendees(); if (screen === 'reports') return call('events', 'Report').then(function (r) { data.report = r; }); }); }
            return Promise.resolve(promise).catch(function (e) { data.error = errorMessage(e); }).then(function () { data.loading = false; });
        }
        function listEvents(offset) { return call('events', 'ListEvents', { offset: offset }).then(function (r) { data.events = offset ? data.events.concat(r.events) : r.events; data.nextOffset = r.nextOffset; if (r.nextOffset !== null) return listEvents(r.nextOffset); }); }
        function changeContent(){var f=data.form;if(f.contentType==='greeting'){var t=selectedTemplate();if(t&&f.heading===t.heading)f.heading='Just for you';if(t&&f.message===t.message)f.message='Wishing you a wonderful day.';Object.keys(f.modules).forEach(function(k){f.modules[k]=false;});f.design.sections=['message'];if(!data.event&&f.privacy==='private')f.privacy='public';}else if(!data.event){f.modules.rsvp=true;f.modules.greetings=true;f.modules.seating=f.attendanceMode!=='online';}data.notice=data.event?'Changing content type may require resolving guests, seating and admissions before saving.':'Choose a category and design for your occasion.';}
        function changeAttendance(){if(data.form.attendanceMode==='online')data.form.modules.seating=false;data.notice='Saved venue and online details are retained. Release assigned seats before changing format.';}
        function changeAdmission(){var f=data.form;if(f.admissionType==='paid'){if(!featureAllowed('paid_event')){showFeature('paid_event');return;}f.modules.tickets=true;}if(f.admissionType==='invite_only')f.modules.tickets=false;data.notice='Admission and visibility are separate. Resolve holds and issued admissions before converting.';}
        function featureAllowed(id){if(!data.access)return true;var f=data.access.features.filter(function(f){return f.id===id;})[0];return !!(f&&f.allowed);}
        function refreshAccess(){return call('events','FeatureAccess').then(function(a){data.access=a;return a;}).catch(function(e){data.error=errorMessage(e);});}
        var featureFocus;
        function showFeature(id){featureFocus=document.activeElement;return refreshAccess().then(function(){var f=data.access&&data.access.features.filter(function(f){return f.id===id;})[0];if(!f)return;data.pendingFeature=clone(f);setTimeout(function(){var el=document.getElementById('de-feature-confirm');if(el)el.focus();},0);});}
        function closeFeature(){if(data.busy)return;data.pendingFeature=null;if(featureFocus&&featureFocus.focus)featureFocus.focus();}
        function featureKeys(e){if(e.key==='Escape'){e.preventDefault();closeFeature();return;}if(e.key!=='Tab')return;var el=document.getElementById('de-feature-confirm'),nodes=Array.prototype.slice.call(el.querySelectorAll('button:not([disabled])'));if(!nodes.length){e.preventDefault();el.focus();return;}if(e.shiftKey&&(document.activeElement===nodes[0]||document.activeElement===el)){e.preventDefault();nodes[nodes.length-1].focus();}else if(!e.shiftKey&&document.activeElement===nodes[nodes.length-1]){e.preventDefault();nodes[0].focus();}}
        function confirmFeature(){var f=data.pendingFeature;if(!f||data.busy)return;return work(call('events','UnlockFeature',{featureId:f.id,price:f.price,quote:f.quote,confirmed:true}),function(){return refreshAccess().then(function(){data.pendingFeature=null;data.notice='Feature unlocked for your profile across its occasions.';if(featureFocus&&featureFocus.focus)featureFocus.focus();});});}
        function searchHosts(){return work(call('events','HostProfiles',{search:data.hostSearch}),function(r){data.hostProfiles=r.profiles;});}
        function saveHostTier(p){return work(call('events','SaveHostTier',{profileId:p.id,tier:p.tier,revision:p.revision}),function(r){p.revision=r.revision;data.notice='Host tier saved. Ticket purchases do not change this tier.';});}
        function loadJoin(){data.joinDetails=null;return call('public','Join',{admission:data.scan||undefined}).then(function(r){data.joinDetails=r;}).catch(function(){});}
        function joinEvent(){return work(call('public','Join',{admission:data.scan||undefined}),function(r){data.joinDetails=r;data.notice='Your attendance is confirmed. Use Join event below.';});}
        function downloadOccasion(){download((data.form.title||'occasion').replace(/[^a-zA-Z0-9_-]/g,'-')+'.html',cardDocument(selectedTemplate(),cardFields(),data.form.design,true),'text/html');}
        function create() { if(data.access&&!data.access.canCreate){data.error='Your host tier cannot create new occasions. Contact an administrator.';return;}navigate('editor', ''); }
        function artRows(all){return window.DavvagCardArt&&data.templateForm.builder&&data.templateForm.builder.version===2?window.DavvagCardArt.flatten(data.templateForm.builder.nodes,!!all):[];}
        function artSelected(){var rows=artRows(false);return data.artSelection.map(function(id){var r=rows.filter(function(r){return r.node.id===id;})[0];return r&&r.node;}).filter(Boolean);}
        function artLocked(n){while(n){if(n.locked)return true;var r=artRows(false).filter(function(r){return r.node===n;})[0];n=r&&r.parent;}return false;}
        function artValue(key,fallback){var n=artSelected()[0];while(n){if(n.props[key]!=null)return n.props[key];var r=artRows(false).filter(function(r){return r.node===n;})[0];n=r&&r.parent;}return fallback;}
        function artElement(id){return document.querySelector('.de-art-board [data-art-id="'+id+'"]');}
        function artRefresh(){var update=function(){if(disposed)return;var board=document.querySelector('.de-art-board'),rect=board&&board.getBoundingClientRect(),boxes=artSelected().map(function(n){var el=artElement(n.id);return el&&el.getBoundingClientRect();}).filter(function(r){return r&&(r.width||r.height);});if(!rect||!boxes.length){data.artBounds=null;return;}var left=Math.min.apply(null,boxes.map(function(b){return b.left;})),top=Math.min.apply(null,boxes.map(function(b){return b.top;})),right=Math.max.apply(null,boxes.map(function(b){return b.right;})),bottom=Math.max.apply(null,boxes.map(function(b){return b.bottom;}));data.artBounds={left:left-rect.left,top:top-rect.top,width:Math.max(1,right-left),height:Math.max(1,bottom-top)};};if(vm&&vm.$nextTick)vm.$nextTick(update);else setTimeout(update,0);}
        function artFit(){var el=document.querySelector('.de-art-viewport');data.artZoom=el&&el.clientWidth?Math.max(0.1,Math.min(1,(el.clientWidth-48)/data.templateForm.builder.canvas.width)):0.4;artRefresh();}
        function artSelect(n,event){if(event&&event.shiftKey){var i=data.artSelection.indexOf(n.id);if(i<0)data.artSelection.push(n.id);else data.artSelection.splice(i,1);}else data.artSelection=[n.id];artRefresh();}
        function artSwitch(scene){data.templateForm.builder=scene;data.templateForm.design.background=scene.canvas.background;data.designerMode='art';data.artSelection=[];data.artBounds=null;data.artTool='select';data.showCardPreview=false;syncVisual();if(vm&&vm.$nextTick)vm.$nextTick(artFit);}
        function startArtCanvas(){if(!featureAllowed('advanced_cards'))return showFeature('advanced_cards');
            var old=data.templateForm.builder;if(old&&old.version===2)return;
            if(!window.confirm('Open a free canvas? Existing blocks will become editable layers. You can undo this change.'))return;rememberDesign();
            var Art=window.DavvagCardArt,b=Art.blank(1200,1500,data.templateForm.design.background),y=90;
            if(old&&old.version===1){b.kind=old.kind;old.blocks.forEach(function(block){var n;if(block.type==='spacer'){y+=block.size*2;return;}if(block.type==='cover'){if(!data.templateForm.design.cover)return;n=Art.create('image',b.canvas);n.props.href=data.templateForm.design.cover;n.props.x=180;n.props.y=y;n.props.width=840;n.props.height=400;y+=420;}else if(block.type==='divider'){n=Art.node('line',{x1:150,y1:y,x2:1050,y2:y,stroke:block.color||data.templateForm.design.accent,'stroke-width':2},'','Divider');y+=30;}else{var size=block.size*2;n=Art.node('text',{x:block.align==='left'?80:block.align==='right'?1120:600,y:y+size,'font-size':size,'font-family':'inherit','font-weight':block.weight,'text-anchor':block.align==='left'?'start':block.align==='right'?'end':'middle',fill:block.color||data.templateForm.design.accent},block.type==='icon'?cardIcons[data.templateForm.design.icon]||'\u2726':block.text,block.type==='icon'?'Icon':block.binding||block.type);n.binding=block.binding||'';y+=size*1.4+block.spacing*2;}b.nodes.push(n);});b.canvas.height=Math.max(1500,Math.min(4000,Math.ceil(y+100)));}
            artSwitch(b);
        }
        function artExample(){if(!window.DavvagArtPresets){data.error='The example did not load. Refresh the app.';return;}if(!window.confirm('Use the Peace and Light example as your card layout? You can undo this change.'))return;rememberDesign();data.designerCodes=[];data.templateForm.design.sections=[];data.templateForm.design.font='serif';data.templateForm.name=data.templateForm.id?data.templateForm.name:'Peace and light greeting';artSwitch(clone(window.DavvagArtPresets.season));}
        function artAdd(type){if(data.templateForm.builder.version!==2)return;rememberDesign();var n=window.DavvagCardArt.create(type,data.templateForm.builder.canvas,data.templateForm.design.accent);data.templateForm.builder.nodes.push(n);artSelect(n);}
        function artToggleTextBox(enabled){var n=artSelected()[0];if(!n||n.tag!=='text'||artLocked(n))return;rememberDesign();if(enabled){var box=window.DavvagCardArt.textBox({width:Math.min(800,data.templateForm.builder.canvas.width-80),height:240});if(vm&&vm.$set)vm.$set(n,'textBox',box);else n.textBox=box;}else if(vm&&vm.$delete)vm.$delete(n,'textBox');else delete n.textBox;artRefresh();}
        function artSetProp(key,value){artSelected().forEach(function(n){if(artLocked(n))return;var next=Object.assign({},n.props);if(value===''||value===null)delete next[key];else next[key]=value;n.props=next;});artRefresh();}
        function artGradient(n){if(!n)return null;var match=/^url\(#([^)]+)\)$/.exec(n.props.fill||'');if(!match)return null;var r=artRows(true).filter(function(r){return r.node.props.id===match[1];})[0];return r?r.node:null;}
        function artSetPaint(mode){var n=artSelected()[0];if(!n||artLocked(n))return;rememberDesign();if(mode==='none'||mode==='solid'){artSetProp('fill',mode==='none'?'none':data.templateForm.design.accent);return;}var Art=window.DavvagCardArt,defs=data.templateForm.builder.nodes.filter(function(n){return n.tag==='defs';})[0];if(!defs){defs=Art.node('defs');data.templateForm.builder.nodes.unshift(defs);}var id='art-'+Art.id().slice(2),gradient=Art.node(mode==='linear'?'linearGradient':'radialGradient',mode==='linear'?{id:id,x1:'0%',y1:'0%',x2:'100%',y2:'100%'}:{id:id,cx:'50%',cy:'50%',r:'50%'},'','Gradient');gradient.children=[Art.node('stop',{offset:0,'stop-color':data.templateForm.design.accent,'stop-opacity':1}),Art.node('stop',{offset:1,'stop-color':data.templateForm.design.background,'stop-opacity':1})];defs.children.push(gradient);artSetProp('fill','url(#'+id+')');}
        function artSetGradient(index,key,value){var gradient=artGradient(artSelected()[0]);if(!gradient)return;var stop=gradient.children.filter(function(n){return n.tag==='stop';})[index];if(stop)stop.props=Object.assign({},stop.props,(function(){var o={};o[key]=value;return o;})());artRefresh();}
        function artGradientDirection(direction){var g=artGradient(artSelected()[0]);if(!g||g.tag!=='linearGradient'||!direction)return;g.props=Object.assign({},g.props,{x1:'0%',y1:'0%',x2:direction==='vertical'?'0%':'100%',y2:direction==='horizontal'?'0%':'100%'});artRefresh();}
        function artRemove(){var ids=data.artSelection.slice();if(!ids.length)return;rememberDesign();artRows(false).slice().reverse().forEach(function(r){if(ids.indexOf(r.node.id)>=0&&!artLocked(r.node)){var i=r.siblings.indexOf(r.node);if(i>=0)r.siblings.splice(i,1);}});data.artSelection=[];artRefresh();}
        function artDuplicate(){rememberDesign();var selected=artSelected(),next=[];artRows(false).slice().reverse().forEach(function(r){if(selected.indexOf(r.node)<0||artLocked(r.node))return;if(selected.some(function(parent){return window.DavvagCardArt.flatten(parent.children).some(function(child){return child.node.id===r.node.id;});}))return;var n=window.DavvagCardArt.duplicate(data.templateForm.builder,r.node);r.siblings.splice(r.siblings.indexOf(r.node)+1,0,n);next.push(n.id);});data.artSelection=next;artRefresh();}
        function artOrder(direction){var n=artSelected()[0],r=artRows(false).filter(function(r){return r.node===n;})[0];if(!r||artLocked(n))return;rememberDesign();var i=r.siblings.indexOf(n),target=direction==='front'?r.siblings.length-1:direction==='back'?0:Math.max(0,Math.min(r.siblings.length-1,i+direction));r.siblings.splice(target,0,r.siblings.splice(i,1)[0]);artRefresh();}
        function artGroup(){var rows=artRows(false).filter(function(r){return data.artSelection.indexOf(r.node.id)>=0;});if(rows.length<2)return;if(rows.some(function(r){return r.parent!==rows[0].parent||artLocked(r.node);})){data.error='Select unlocked layers from the same group to group them.';return;}rememberDesign();var siblings=rows[0].siblings,index=Math.min.apply(null,rows.map(function(r){return siblings.indexOf(r.node);})),g=window.DavvagCardArt.node('g',{},'','Group');g.children=rows.map(function(r){return r.node;});g.children.forEach(function(n){siblings.splice(siblings.indexOf(n),1);});siblings.splice(index,0,g);artSelect(g);}
        function artUngroup(){var n=artSelected()[0],r=artRows(false).filter(function(r){return r.node===n;})[0];if(!r||n.tag!=='g'||artLocked(n))return;rememberDesign();var Art=window.DavvagCardArt,inherit={};['fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','font-family','font-size','font-weight','font-style','letter-spacing','text-anchor'].forEach(function(k){if(n.props[k]!=null)inherit[k]=n.props[k];});var children=n.children;children.forEach(function(child){var p=Object.assign({},inherit,child.props);p.transform=Art.transform(n.motion)+' '+(n.props.transform||'')+' '+Art.transform(child.motion)+' '+(child.props.transform||'');if(n.props.opacity!=null)p.opacity=Number(n.props.opacity)*Number(child.props.opacity==null?1:child.props.opacity);child.props=p;child.motion=Art.motion();});r.siblings.splice.apply(r.siblings,[r.siblings.indexOf(n),1].concat(children));data.artSelection=children.map(function(c){return c.id;});artRefresh();}
        function artToggle(n,key){rememberDesign();n[key]=!n[key];artRefresh();}
        function artExpandSymbol(){var n=artSelected()[0],row=artRows(false).filter(function(r){return r.node===n;})[0];if(!row||n.tag!=='use'||artLocked(n))return;var source=artRows(true).filter(function(r){return r.node.props.id===(n.props.href||'').slice(1);})[0];if(!source)return;rememberDesign();var Art=window.DavvagCardArt,group=Art.node('g',{},'',source.node.label+' copy'),child=Art.duplicate(data.templateForm.builder,source.node),c=data.templateForm.builder.canvas;child.motion=clone(source.node.motion);group.id=n.id;group.motion=clone(n.motion);group.props=Object.assign({},n.props);delete group.props.href;delete group.props.x;delete group.props.y;delete group.props.width;delete group.props.height;var x=String(n.props.x||0),y=String(n.props.y||0);x=parseFloat(x)*(x.indexOf('%')>=0?c.width/100:1);y=parseFloat(y)*(y.indexOf('%')>=0?c.height/100:1);group.props.transform=(n.props.transform||'')+' translate('+x+' '+y+')';group.children=[child];row.siblings.splice(row.siblings.indexOf(n),1,group);artSelect(group);}
        function artPrepare(){var n=artSelected()[0],el=n&&artElement(n.id);rememberDesign();if(!el||!el.getBBox||artLocked(n))return;var b=el.getBBox(),m=n.motion,ox=b.x+b.width/2,oy=b.y+b.height/2,dx=ox-m.ox,dy=oy-m.oy,angle=m.rotation*Math.PI/180;m.x+=-dx+Math.cos(angle)*m.sx*dx-Math.sin(angle)*m.sy*dy;m.y+=-dy+Math.sin(angle)*m.sx*dx+Math.cos(angle)*m.sy*dy;m.ox=ox;m.oy=oy;}
        function artPoint(event,target){var svg=document.querySelector('.de-art-board svg'),point=svg.createSVGPoint();point.x=event.clientX;point.y=event.clientY;return point.matrixTransform(target.getScreenCTM?target.getScreenCTM().inverse():target);}
        function artPointerDown(event){
            if(event.button!==0||data.busy)return;var svg=document.querySelector('.de-art-board svg');if(!svg)return;
            var board=document.querySelector('.de-art-board');if(board&&board.focus)board.focus({preventScroll:true});
            if(data.artTool==='draw'){
                event.preventDefault();rememberDesign();var drawMap=svg.getScreenCTM().inverse(),start=artPoint(event,drawMap),n=window.DavvagCardArt.node('path',{d:'M'+start.x.toFixed(1)+' '+start.y.toFixed(1),fill:'none',stroke:data.templateForm.design.accent,'stroke-width':5,'stroke-linecap':'round','stroke-linejoin':'round'},'','Drawing'),points=1;data.templateForm.builder.nodes.push(n);data.artSelection=[n.id];data.artDragging=true;
                artTrack(function(e){if(points>=300)return;var p=artPoint(e,drawMap);n.props.d+='L'+p.x.toFixed(1)+' '+p.y.toFixed(1);points++;},function(){data.artTool='select';});return;
            }
            var element=event.target.closest&&event.target.closest('[data-art-id]');if(!element){data.artSelection=[];artRefresh();return;}var id=element.getAttribute('data-art-id'),row=artRows(false).filter(function(r){return r.node.id===id;})[0];if(!row)return;
            if(event.shiftKey){artSelect(row.node,event);return;}var ancestorSelected=artSelected().some(function(n){return window.DavvagCardArt.flatten(n.children).some(function(r){return r.node===row.node;});});if(data.artSelection.indexOf(id)<0&&!ancestorSelected)artSelect(row.node);if(artSelected().some(artLocked))return;
            event.preventDefault();rememberDesign();var selected=artSelected().filter(function(n){return !artLocked(n)&&!artRows(false).some(function(r){return r.node!==n&&data.artSelection.indexOf(r.node.id)>=0&&window.DavvagCardArt.flatten(r.node.children).some(function(child){return child.node===n;});});});
            var starts=selected.map(function(n){var el=artElement(n.id),parent=el.parentNode;var map=parent.getScreenCTM().inverse();return {n:n,map:map,start:artPoint(event,map),x:n.motion.x,y:n.motion.y};});data.artDragging=true;
            artTrack(function(e){starts.forEach(function(s){var p=artPoint(e,s.map),snap=data.artSnap?5:0.1;s.n.motion.x=Math.round((s.x+p.x-s.start.x)/snap)*snap;s.n.motion.y=Math.round((s.y+p.y-s.start.y)/snap)*snap;});});
        }
        function artTrack(move,done){if(artCleanup)artCleanup();var onMove=function(e){move(e);artRefresh();},onUp=function(){document.removeEventListener('pointermove',onMove);document.removeEventListener('pointerup',onUp);data.artDragging=false;artCleanup=null;if(done)done();artRefresh();};artCleanup=onUp;document.addEventListener('pointermove',onMove);document.addEventListener('pointerup',onUp);}
        function artTransformPointer(event,mode){
            event.preventDefault();event.stopPropagation();var n=artSelected()[0],el=n&&artElement(n.id);if(!el||!el.getBBox||artLocked(n)||artSelected().length!==1)return;artPrepare();var boxStart=n.textBox?clone(n.textBox):null,b=el.getBBox(),m=clone(n.motion),start={x:event.clientX,y:event.clientY},r=el.getBoundingClientRect(),center={x:r.left+r.width/2,y:r.top+r.height/2},angle=Math.atan2(start.y-center.y,start.x-center.x),parent=el.parentNode.getScreenCTM().inverse(),p0=artPoint(event,parent);data.artDragging=true;
            artTrack(function(e){if(mode==='rotate'){var delta=(Math.atan2(e.clientY-center.y,e.clientX-center.x)-angle)*180/Math.PI;n.motion.rotation=Math.round((m.rotation+delta)/(data.artSnap?5:0.1))*(data.artSnap?5:0.1);}else{var p=artPoint(e,parent),theta=-m.rotation*Math.PI/180,dx=p.x-p0.x,dy=p.y-p0.y,localX=dx*Math.cos(theta)-dy*Math.sin(theta),localY=dx*Math.sin(theta)+dy*Math.cos(theta);if(n.tag==='text'&&n.textBox){var oldWidth=boxStart.width,oldHeight=boxStart.height,width=Math.max(1,Math.min(10000,oldWidth+2*localX/m.sx)),height=Math.max(1,Math.min(10000,oldHeight+2*localY/m.sy));if(e.shiftKey)height=Math.max(1,Math.min(10000,oldHeight*width/oldWidth));n.textBox.width=Math.round(width*10000)/10000;n.textBox.height=Math.round(height*10000)/10000;var anchor=artValue('text-anchor','start'),cx=(anchor==='middle'?0:anchor==='end'?-0.5:0.5)*(width-oldWidth),cy=(height-oldHeight)/2,rotation=m.rotation*Math.PI/180;n.motion.x=m.x-Math.cos(rotation)*m.sx*cx+Math.sin(rotation)*m.sy*cy;n.motion.y=m.y-Math.sin(rotation)*m.sx*cx-Math.cos(rotation)*m.sy*cy;return;}var sx=Math.max(0.02,Math.min(50,m.sx+2*localX/Math.max(1,b.width))),sy=Math.max(0.02,Math.min(50,m.sy+2*localY/Math.max(1,b.height)));if(e.shiftKey)sy=m.sy*sx/m.sx;n.motion.sx=sx;n.motion.sy=Math.max(0.02,Math.min(50,sy));}});
        }
        function artAlign(axis){var board=document.querySelector('.de-art-board svg');if(!board)return;rememberDesign();var c=data.templateForm.builder.canvas,root=board.getBoundingClientRect();artSelected().forEach(function(n){if(artLocked(n))return;var el=artElement(n.id),r=el&&el.getBoundingClientRect();if(!r)return;var dx=axis==='left'?-((r.left-root.left)/data.artZoom):axis==='center'?(c.width/2-(r.left+r.width/2-root.left)/data.artZoom):axis==='right'?(c.width-(r.right-root.left)/data.artZoom):0,dy=axis==='top'?-((r.top-root.top)/data.artZoom):axis==='middle'?(c.height/2-(r.top+r.height/2-root.top)/data.artZoom):axis==='bottom'?(c.height-(r.bottom-root.top)/data.artZoom):0;var matrix=el.parentNode.getScreenCTM().inverse(),a=board.createSVGPoint(),z=board.createSVGPoint();a.x=dx*data.artZoom;a.y=dy*data.artZoom;var pa=a.matrixTransform(matrix),pz=z.matrixTransform(matrix);n.motion.x+=pa.x-pz.x;n.motion.y+=pa.y-pz.y;});artRefresh();}
        function artKeys(e){if(/^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)||e.target.isContentEditable)return;if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'){e.preventDefault();if(e.shiftKey)redoDesign();else undoDesign();return;}if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='d'){e.preventDefault();artDuplicate();return;}if(e.key==='Delete'||e.key==='Backspace'){e.preventDefault();artRemove();return;}var map={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};if(map[e.key]){e.preventDefault();rememberDesign();artSelected().forEach(function(n){if(!artLocked(n)){n.motion.x+=map[e.key][0]*(e.shiftKey?10:1);n.motion.y+=map[e.key][1]*(e.shiftKey?10:1);}});artRefresh();}}
        function artImport(event,append){
            var files=Array.prototype.slice.call(event.target.files||[]);event.target.value='';if(!files.length)return Promise.resolve();if(files.length>3||files.some(function(f){return f.size>250000;})){data.error='Choose one SVG/HTML card and its CSS file, up to 250 KB each.';return Promise.resolve();}data.artImportBusy=true;data.error='';
            return Promise.all(files.map(function(f){return new Promise(function(resolve,reject){var r=new FileReader();r.onload=function(){resolve({name:f.name,text:r.result});};r.onerror=function(){reject(Error('The artwork file could not be read.'));};r.readAsText(f);});})).then(function(items){if(disposed)return;var source=items.filter(function(f){return /\.(svg|html?)$/i.test(f.name);})[0],styles=items.filter(function(f){return /\.css$/i.test(f.name);}).map(function(f){return f.text;}).join('\n');if(!source)throw Error('Choose an SVG or HTML artwork file.');if(/<link\b[^>]*rel=["']stylesheet/i.test(source.text)&&!styles)throw Error('Select the matching CSS file together with the HTML file to preserve its colours and lettering.');var Art=window.DavvagCardArt,scene=Art.parse(source.text,styles);
                if(append&&data.templateForm.builder&&data.templateForm.builder.version===2){var c=data.templateForm.builder.canvas,group=Art.node('g',{},'',source.name.replace(/\.[^.]+$/,'')),scale=Math.min(c.width*0.6/scene.canvas.width,c.height*0.6/scene.canvas.height);group.children=scene.nodes;group.motion.sx=group.motion.sy=scale;group.motion.x=(c.width-scene.canvas.width*scale)/2;group.motion.y=(c.height-scene.canvas.height*scale)/2;var candidate=clone(data.templateForm.builder);candidate.nodes.push(group);Art.normalise(candidate);rememberDesign();data.templateForm.builder.nodes.push(group);artSelect(group);}
                else{if(!window.confirm('Replace this card with the imported artwork? You can undo the import.'))return;rememberDesign();data.designerCodes=[];data.templateForm.design.sections=[];artSwitch(scene);}data.notice='Artwork imported as editable vector layers.';
            }).catch(function(e){data.error=errorMessage(e);}).then(function(){data.artImportBusy=false;});
        }
        function artAddImage(event){var f=event.target.files&&event.target.files[0];if(!f)return;if(['image/jpeg','image/png','image/webp'].indexOf(f.type)<0||f.size>10000000){data.error='Choose a JPEG, PNG or WebP image under 10 MB.';return;}artAdd('image');return uploadCardImage(event,'art',artSelected()[0].id);}
        function artExportSvg(){try{var svg=window.DavvagCardArt.render(data.templateForm.builder,false);svg=svg.replace('>','><style>'+cardFontRules(data.templateForm.design)+'svg{font-family:'+cardFontFamily(data.templateForm.design)+'}</style>');download((data.templateForm.name||'card').replace(/[^a-zA-Z0-9_-]/g,'-')+'.svg',svg,'image/svg+xml');}catch(e){data.error=errorMessage(e);}}
        function occasionName(id){var occasion=data.occasions.filter(function(o){return o.id===id;})[0];return occasion?occasion.label:id;}
        function applyAdminSettings(settings){data.adminSettings=settings;data.customOccasions=clone(settings.occasions.filter(function(o){return !o.builtin;}));data.occasions=clone(settings.occasions);data.systemFonts=clone((settings.fonts||[]).filter(function(f){return f.active;}));}
        function addOccasion(){var label=data.newOccasion.trim();if(!label){data.error='Enter an occasion name.';return;}if(data.occasions.concat(data.customOccasions).some(function(o){return o.label.toLowerCase()===label.toLowerCase();})){data.error='An occasion with this name already exists.';return;}data.customOccasions.push({id:'',label:label,active:true,builtin:false});data.newOccasion='';data.error='';return true;}
        function saveAdminSettings(section){
            if(!data.adminSettings||!data.session.actor.admin)return Promise.resolve();
            var input={section:section,revision:data.adminSettings.revision};
            if(section==='google')input.google=clone(data.adminSettings.google);else if(section==='access')input.access=clone(data.adminSettings.access);else input.occasions=clone(data.customOccasions);
            return work(call('events','SaveAdminSettings',input),function(settings){
                // Keep unsaved edits in the other panel while updating the shared revision.
                var google=clone(data.adminSettings.google),occasions=clone(data.customOccasions);
                applyAdminSettings(settings);if(section==='google')data.customOccasions=occasions;else data.adminSettings.google=google;
                if(section==='access'){data.notice='Host access policy saved.';refreshAccess();return;}data.notice=section==='google'?'Google Drive settings saved. Event owners can connect from Media.':'Custom occasions saved and available for new events and templates.';
            });
        }
        function initializeEventForm(t) { var now = new Date(Date.now() + 7 * 86400000); var end = new Date(now.getTime() + 4 * 3600000); data.form = { contentType:'event',admissionType:'free',attendanceMode:'in_person',joinUrl:'',platform:'',joiningInstructions:'',sender:'',recipient:'',title: '', occasion: t.occasion, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC', start: now.toISOString().replace(/\.\d+Z$/, 'Z'), end: end.toISOString().replace(/\.\d+Z$/, 'Z'), rsvpDeadline: '', venue: '', address: '', maps: '', hosts: '', heading: t.heading, message: t.message, capacity: 100, privacy: 'private', moderation: true, nameLookup: false, gateCode: '', design: normalDesign(t.design), agenda: [], modules: { rsvp: true, seating: true, greetings: true, media: false, tickets: false }, windows: { rsvp: true, checkin: true, greetings: true, media: false, sales: true }, wallSeconds: 10, mediaMaxFiles: 10, mediaMaxBytes: 52428800 }; if(!featureAllowed('seating'))data.form.modules.seating=false;data.form.templateId=t.id||t.occasion+'-v1';data.form.templateVersion=t.version||1;data.form.templateSnapshot=t.html?clone(t):null;hydrateDates(); }
        function selectedTemplate() { var f=data.form;if(publicScreen&&!f.templateSnapshot)return null;if(f.templateSnapshot)return Object.assign({occasion:f.occasion,design:f.design},f.templateSnapshot);return data.templates.filter(function(t){return t.id===f.templateId&&t.version===(f.templateVersion||1);})[0] || data.templates.filter(function(t){return t.occasion===f.occasion;})[0] || null; }
        function hydrateDates() { data.pickerDates={start:localDate(data.form.start,data.form.timezone),end:localDate(data.form.end,data.form.timezone),rsvpDeadline:localDate(data.form.rsvpDeadline,data.form.timezone)};try{data.timezones=data.session&&data.session.timezones?data.session.timezones:(Intl.supportedValuesOf?Intl.supportedValuesOf('timeZone'):['UTC','Asia/Colombo','Asia/Kolkata','Asia/Dubai','Europe/London','Europe/Paris','America/New_York','America/Los_Angeles','Australia/Sydney']);}catch(e){data.timezones=['UTC'];}if(data.timezones.indexOf(data.form.timezone)<0)data.timezones.unshift(data.form.timezone);if(data.timezones.indexOf('UTC')<0)data.timezones.unshift('UTC'); }
        function changeTimezone() { data.notice='The dates and times you enter will use '+data.form.timezone.replace(/_/g,' ')+'.'; }
        function continueToDesign() {
            data.error='';var f=data.form;
            if(!f.title){data.error='Add a title to continue.';return;}
            if(f.contentType!=='greeting'){
                if(!data.pickerDates.start||!data.pickerDates.end){data.error='Add start and end dates to continue.';return;}
                if(data.pickerDates.end<=data.pickerDates.start){data.error='Choose an end time after the start time.';return;}
                if(f.attendanceMode==='online'){try{var u=new URL(f.joinUrl);if(u.protocol!=='https:'||u.username||u.password||/[\\\s]/.test(f.joinUrl))throw Error();}catch(e){data.error='Enter an HTTPS join URL without embedded credentials.';return;}}
                else if(!f.venue||!f.address){data.error='Add a venue name and address to continue.';return;}
            }
            data.editorStep='design';var selected=selectedTemplate();if(!selected||(selected.occasion!==f.occasion&&selected.occasion!=='all')){var options=data.templates.filter(function(t){return t.active!==false&&(t.occasion===f.occasion||t.occasion==='all');});if(options.length)chooseTemplate(options[0]);}
        }
        function reviewInvitation() {var before=data.editorStep;continueToDesign();if(data.error){data.editorStep=before;return;}return saveEvent();}
        function chooseTemplate(t) { if(isTemplateLocked(t)){previewTemplate(t);return;} if(!data.form.design){initializeEventForm(t);return;}var previous=selectedTemplate();var useWording=t.occasion===data.form.occasion||t.occasion==='all';if(useWording&&(!data.form.heading||(previous&&data.form.heading===previous.heading)))data.form.heading=t.heading;if(useWording&&(!data.form.message||(previous&&data.form.message===previous.message)))data.form.message=t.message;data.form.templateId=t.id;data.form.templateVersion=t.version;data.form.templateSnapshot=clone(t);data.form.design=normalDesign(t.design); }
        function cardFields() {var f=data.form,g=f.contentType==='greeting',online=f.attendanceMode==='online';return {contentType:f.contentType,title:f.title||'Your occasion',sender:f.sender,recipient:f.recipient,personalizedGreeting:!!f.personalizedGreeting,hosts:g?(f.sender||f.hosts):f.hosts,heading:f.heading,message:f.message,venue:g?'':online?'Online':f.venue||'Your chosen venue',address:g||online?'':f.address,start:g?'':screen==='editor'?readableLocal(data.pickerDates.start):date(f.start),end:g?'':screen==='editor'?readableLocal(data.pickerDates.end):date(f.end),rsvpDeadline:g?'':screen==='editor'?readableLocal(data.pickerDates.rsvpDeadline):date(f.rsvpDeadline),timezone:g?'':f.timezone};}
        function templateImage(t){var value=t.thumbnail||'';return (/^data:image\/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value)&&value.length<=100000)||/^assets\/davvag-events\/(?:[a-zA-Z0-9_-]+\/)*[a-zA-Z0-9_-]+\.(png|jpe?g|webp)$/.test(value)?value:'';}
        function previewTemplate(t){
            if(data.busy)return;data.error='';templateReturnFocus=document.activeElement;data.pendingTemplate=clone(t);
            setTimeout(function(){if(disposed)return;var el=document.getElementById('de-template-unlock');if(el)el.focus();},0);
        }
        function closeTemplatePreview(force){if(data.busy&&force!==true)return;data.pendingTemplate=null;setTimeout(function(){if(templateReturnFocus&&templateReturnFocus.isConnected!==false&&templateReturnFocus.focus)templateReturnFocus.focus();},0);}
        function applyPreviewTemplate(){var t=data.pendingTemplate;if(!t||isTemplateLocked(t)||data.busy)return;if(screen==='editor')chooseTemplate(t);else openTemplateEditor(t);closeTemplatePreview();}
        function previewKeys(e){
            if(e.key==='Escape'){e.preventDefault();closeTemplatePreview();return;}
            if(e.key!=='Tab')return;var el=document.getElementById('de-template-unlock');if(!el)return;
            var nodes=Array.prototype.slice.call(el.querySelectorAll('button:not([disabled]),a[href],iframe,select')).filter(function(node){return node.getClientRects().length;});
            if(!nodes.length){e.preventDefault();el.focus();return;}
            if(e.shiftKey&&(document.activeElement===nodes[0]||document.activeElement===el)){e.preventDefault();nodes[nodes.length-1].focus();}
            else if(!e.shiftKey&&(document.activeElement===nodes[nodes.length-1]||document.activeElement===el)){e.preventDefault();nodes[0].focus();}
        }
        function templateThumbnail(t) {return cardDocument(t,{title:'Your celebration',hosts:'Together with you',heading:t.heading,venue:'A beautiful place',start:'Saturday, 12 June',message:t.message},t.design);}
        function normalDesign(d) {return Object.assign({accent:'#264b42',background:'#f4f9f6',font:'serif',customFont:null,cover:'',backgroundImage:'',iconImage:'',icon:'sparkle',animation:'float',layout:'classic',sections:['message','details','agenda','rsvp','seating','greetings','media','tickets']},clone(d||{}));}
        function ownsTemplate(t) {return !!(data.session&&data.session.actor&&t&&((t.createdBy&&String(t.createdBy)===String(data.session.actor.id))||t.ownedByMe));}
        function canEditTemplate(t) {return ownsTemplate(t)||!!(t&&t.inLibrary)||!!(t&&data.wallet.owned.indexOf(t.id)>=0);}
        function personalTemplates() {
            var library={};data.usedTemplates.forEach(function(t){if(!library[t.id]||library[t.id].version<t.version)library[t.id]=t;});
            data.templates.forEach(function(t){if(ownsTemplate(t)||data.wallet.owned.indexOf(t.id)>=0)library[t.id]=t;});
            return Object.keys(library).map(function(id){return library[id];});
        }
        function openTemplateEditor(t) {
            if(t&&!canEditTemplate(t)){data.error='Edit a template you created, used on your events, or purchased.';return;}
            if(screen!=='template-editor'){navigate('template-editor'+(t?'?templateId='+encodeURIComponent(t.id)+'&templateVersion='+t.version:''),'');return;}
            var base=t||data.templates.filter(function(item){return !item.custom;})[0]||{html:'',css:'',design:{}};
            var own=ownsTemplate(t),copy=!!t&&!own;
            data.templateForm={id:own&&t.custom?t.id:null,version:own&&t.custom?t.version:0,name:t?t.name+(copy?' (private copy)':''):'My celebration card',thumbnail:base.thumbnail||'',occasion:t?t.occasion:'all',html:base.html||'',css:base.css||'',heading:base.heading||'You are invited',message:base.message||'',priceCredits:own?base.priceCredits||0:0,visibility:own?base.visibility||'private':'private',privateOnly:copy||!!base.privateOnly,active:t?t.active!==false:true,design:normalDesign(base.design),builder:t&&base.builder?clone(base.builder):null};
            if(copy){data.templateForm.sourceTemplateId=base.id;data.templateForm.sourceTemplateVersion=base.version;}
            else if(own&&base.sourceTemplateId){data.templateForm.sourceTemplateId=base.sourceTemplateId;data.templateForm.sourceTemplateVersion=base.sourceTemplateVersion;}
            data.designerCodes=['participation','greeting','media'].filter(function(key){return data.templateForm.html.indexOf('['+key+']')>=0;});data.templateBuilderOpen=true;
            data.designerMode=data.templateForm.builder?(data.templateForm.builder.version===2?'art':'visual'):'html';data.selectedBlockId=data.templateForm.builder&&data.templateForm.builder.version===1&&data.templateForm.builder.blocks[0]?data.templateForm.builder.blocks[0].id:'';data.designHistory=[];data.designRedo=[];data.showCardPreview=false;
        }
        function newVisualTemplate() {if(screen!=='template-editor'){navigate('template-editor','');return;}openTemplateEditor(null);startCardPreset('invitation');}
        function designerFields(){return {title:'An evening to remember',hosts:'Your hosts',sender:'Your name',recipient:'Someone special',heading:data.templateForm.heading||'You are invited',venue:'The Garden House',address:'24 Orchard Lane',start:'Saturday, 12 June at 5:00 PM',end:'Saturday, 12 June at 9:00 PM',message:data.templateForm.message||'We would love to celebrate with you.',timezone:'Event time',rsvpDeadline:'1 June'};}
        function editableTemplate(){return data.templateForm.builder?Object.assign({},data.templateForm,compileBuilder(data.templateForm.builder,data.designerCodes)):data.templateForm;}
        function syncVisual(){if(data.templateForm.builder){var compiled=compileBuilder(data.templateForm.builder,data.designerCodes);data.templateForm.html=compiled.html;data.templateForm.css=compiled.css;}}
        function rememberDesign(){var snapshot=JSON.stringify({form:data.templateForm,codes:data.designerCodes,mode:data.designerMode});if(data.designHistory[data.designHistory.length-1]!==snapshot){data.designHistory.push(snapshot);if(data.designHistory.length>20)data.designHistory.shift();}data.designRedo=[];}
        function restoreDesign(snapshot){var state=JSON.parse(snapshot);data.templateForm=state.form;data.designerCodes=state.codes;data.designerMode=state.mode;data.artSelection=[];data.artBounds=null;data.selectedBlockId=state.form.builder&&state.form.builder.version===1&&state.form.builder.blocks[0]?state.form.builder.blocks[0].id:'';}
        function undoDesign(){if(!data.designHistory.length)return;data.designRedo.push(JSON.stringify({form:data.templateForm,codes:data.designerCodes,mode:data.designerMode}));restoreDesign(data.designHistory.pop());}
        function redoDesign(){if(!data.designRedo.length)return;data.designHistory.push(JSON.stringify({form:data.templateForm,codes:data.designerCodes,mode:data.designerMode}));restoreDesign(data.designRedo.pop());}
        function startCardPreset(kind){data.templateForm.builder=builderPreset(kind);data.designerMode='visual';data.designerCodes=kind==='invitation'?['participation','greeting','media']:[];data.templateForm.design.sections=kind==='invitation'?['message','details','rsvp','greetings','media']:[];if(kind==='greeting'){data.templateForm.heading='Just for you';data.templateForm.message='Wishing you a wonderful day.';data.templateForm.design.icon='heart';}data.selectedBlockId=data.templateForm.builder.blocks[0]?data.templateForm.builder.blocks[0].id:'';syncVisual();}
        function applyCardPreset(kind){if(data.templateForm.builder&&data.templateForm.builder.version===1&&data.templateForm.builder.kind===kind)return;if(!window.confirm('Replace the current card layout? You can undo this change.'))return;rememberDesign();startCardPreset(kind);}
        function addCardBlock(type,binding){if(!data.templateForm.builder)return;if(data.templateForm.builder.blocks.length>=32){data.error='A card can contain up to 32 blocks.';return;}rememberDesign();var b=builderBlock(type,type==='heading'?'Your heading':type==='text'?'Write something lovely':'',binding);data.templateForm.builder.blocks.push(b);data.selectedBlockId=b.id;}
        function removeCardBlock(id){rememberDesign();var list=data.templateForm.builder.blocks,index=list.findIndex(function(b){return b.id===id;});if(index<0)return;list.splice(index,1);data.selectedBlockId=list[Math.min(index,list.length-1)]?list[Math.min(index,list.length-1)].id:'';}
        function duplicateCardBlock(id){var list=data.templateForm.builder.blocks,b=list.filter(function(b){return b.id===id;})[0];if(!b||list.length>=32)return;rememberDesign();var copy=clone(b);copy.id=builderBlock(b.type).id;list.splice(list.indexOf(b)+1,0,copy);data.selectedBlockId=copy.id;}
        function moveCardBlock(id,delta){var list=data.templateForm.builder.blocks,index=list.findIndex(function(b){return b.id===id;}),target=index+delta;if(index<0||target<0||target>=list.length)return;rememberDesign();list.splice(target,0,list.splice(index,1)[0]);}
        function dragCardBlock(event,b){data.dragBlockId=b.id;event.dataTransfer.setData('text/plain',b.id);event.dataTransfer.effectAllowed='move';}
        function dropCardBlock(event,target){var id=data.dragBlockId;if(!id||id===target.id)return;var list=data.templateForm.builder.blocks,index=list.findIndex(function(b){return b.id===id;}),to=list.indexOf(target);if(index<0||to<0)return;rememberDesign();list.splice(to,0,list.splice(index,1)[0]);data.dragBlockId='';}
        function blockText(b){return b.binding?designerFields()[b.binding]||'':b.text;}
        function blockLabel(b){return b.binding?b.binding==='rsvpDeadline'?'Reply deadline':b.binding.charAt(0).toUpperCase()+b.binding.slice(1):b.type==='cover'?'Image':b.type.charAt(0).toUpperCase()+b.type.slice(1);}
        function blockStyle(b){return {fontSize:b.size+'px',textAlign:b.align,fontWeight:b.weight,color:b.color||data.templateForm.design.accent,marginBottom:b.spacing+'px',minHeight:b.type==='spacer'?b.size+'px':''};}
        function editBlockText(event,b){var text=event.target.textContent;if(text===b.text||b.binding)return;rememberDesign();b.text=text.slice(0,2000);}
        function convertToVisual(){
            if(!window.confirm('Convert this HTML to movable blocks? Text and image placeholders are kept; custom layout CSS is replaced. You can undo the conversion.'))return;
            var doc=new DOMParser().parseFromString(data.templateForm.html.replace(/\[(participation|greeting|media)\]/g,''),'text/html'),blocks=[];
            function walk(node){if(node.nodeType===3){var value=node.textContent.trim();if(!value)return;value.split(/(\{\{\s*[a-zA-Z]+\s*\}\})/g).filter(Boolean).forEach(function(text){if(!text.trim())return;var token=/^\{\{\s*([a-zA-Z]+)\s*\}\}$/.exec(text),field=token&&token[1],heading=/^H[1-6]$/.test(node.parentNode.nodeName);blocks.push(field==='cover'?builderBlock('cover'):field==='icon'?builderBlock('icon'):builderBlock(heading?'heading':'text',field?'':text,field&&builderFields.indexOf(field)>=0?field:''));});return;}if(node.nodeType!==1)return;if(['SCRIPT','STYLE','IFRAME','OBJECT','FORM'].indexOf(node.nodeName)>=0)return;if(node.nodeName==='HR'){blocks.push(builderBlock('divider'));return;}Array.prototype.forEach.call(node.childNodes,walk);}
            walk(doc.body);if(blocks.length>32){data.error='This HTML has more than 32 text blocks. Simplify it in HTML mode before converting.';return;}rememberDesign();data.templateForm.builder={version:1,kind:'invitation',blocks:blocks};data.designerMode='visual';data.selectedBlockId=blocks[0]?blocks[0].id:'';syncVisual();
        }
        function enterHtmlMode(){if(!data.templateForm.builder)return;if(data.templateForm.builder.version===2){data.error='Use vector import or the canvas controls to edit this artwork.';return;}rememberDesign();syncVisual();data.templateForm.builder=null;data.designerMode='html';data.notice='Editing HTML directly. Convert to visual blocks to return to the visual designer.';}
        function exportCard(){try{syncVisual();}catch(e){data.error=errorMessage(e);return;}download((data.templateForm.name||'greeting-card').replace(/[^a-zA-Z0-9_-]/g,'-')+'.html',cardDocument(editableTemplate(),designerFields(),data.templateForm.design,true),'text/html');}
        function buildVisualTemplate() {
            applyCardPreset('invitation');
        }
        function updateDesignerCodes(){data.templateForm.html=data.templateForm.html.replace(/\[(media|greeting|participation)\]/g,'')+data.designerCodes.map(function(key){return '['+key+']';}).join('');var map={participation:'rsvp',greeting:'greetings',media:'media'};data.templateForm.design.sections=data.templateForm.design.sections.filter(function(name){return ['rsvp','greetings','media'].indexOf(name)<0;}).concat(data.designerCodes.map(function(key){return map[key];}));syncVisual();}
        function saveTemplate() {if(data.imageBusy||data.fontBusy||data.artImportBusy||data.busy)return;try{syncVisual();}catch(e){data.error=errorMessage(e);return Promise.resolve();}var payload=clone(data.templateForm);if(payload.privateOnly||payload.sourceTemplateId){payload.visibility='private';payload.priceCredits=0;}return work(call('events','SaveTemplate',payload),function(t){data.templates=data.templates.filter(function(old){return old.id!==t.id;});data.templates.push(t);data.templateForm=clone(t);data.designHistory=[];data.designRedo=[];if(screen==='template-editor'){query.set('templateId',t.id);query.set('templateVersion',t.version);history.replaceState(null,'',location.pathname+location.search+location.hash.split('?')[0]+'?'+query.toString());}data.notice=t.visibility==='market'?'Your original template is published in the market.':'Template saved privately to your library.';});}
        function templatePrice(t){return t.priceCredits>0?(data.wallet.owned.indexOf(t.id)>=0?'Unlocked':t.priceCredits+' credits'):'Free';}
        function isTemplateLocked(t){return t.priceCredits>0&&!ownsTemplate(t)&&data.wallet.owned.indexOf(t.id)<0;}
        function loadWallet(){return call('events','TemplateWallet').then(function(w){data.wallet=w;data.usedTemplates=w.usedTemplates||[];data.walletLoaded=true;}).catch(function(){data.wallet={available:false,balance:null,owned:[]};data.walletLoaded=true;});}
        function unlockTemplate(){var t=data.pendingTemplate;if(!t||data.busy)return;return work(call('events','UnlockTemplate',{templateId:t.id,templateVersion:t.version,priceCredits:t.priceCredits}),function(){if(data.wallet.owned.indexOf(t.id)<0)data.wallet.owned.push(t.id);closeTemplatePreview(true);if(screen==='editor')chooseTemplate(t);data.notice='Design unlocked. You can reuse it on your events.';loadWallet();});}
        function useDesignerTemplate(){var t=data.templates.filter(function(t){return t.id===data.templateForm.id;})[0];if(!t)t=data.templates.filter(function(t){return t.name===data.templateForm.name&&!t.custom;})[0];if(!t){data.error='Save this reusable template before using it on an event.';return;}if(isTemplateLocked(t)){previewTemplate(t);return;}try{sessionStorage.setItem('davvag-events-card-choice',JSON.stringify({id:t.id,design:data.templateForm.design,heading:data.templateForm.heading,message:data.templateForm.message,at:Date.now()}));}catch(e){}location.hash='#/app/davvag-events/editor?'+(eventId?'eventId='+encodeURIComponent(eventId)+'&':'')+'templateId='+encodeURIComponent(t.id);}
        function applyRequestedTemplate(){var id=query.get('templateId');if(!id)return;var t=data.templates.filter(function(t){return t.id===id;})[0];if(t){if(!eventId&&t.occasion!=='all')data.form.occasion=t.occasion;chooseTemplate(t);try{var choice=JSON.parse(sessionStorage.getItem('davvag-events-card-choice')||'null');sessionStorage.removeItem('davvag-events-card-choice');if(choice&&choice.id===id&&Date.now()-choice.at<900000&&!isTemplateLocked(t)){data.form.design=normalDesign(choice.design);data.form.heading=choice.heading;data.form.message=choice.message;}}catch(e){}if(eventId)data.editorStep='design';}query.delete('templateId');}
        function setCardImage(target,key,value){if(target==='art'){var row=artRows(false).filter(function(r){return r.node.id===key;})[0];if(row){rememberDesign();row.node.props=Object.assign({},row.node.props,{href:value});artRefresh();}return;}if(target==='template'&&key==='thumbnail')data.templateForm.thumbnail=value;else (target==='template'?data.templateForm.design:data.form.design)[key]=value;}
        function registerFont(font){
            if(!embeddedFont({font:'custom',customFont:font})||loadedFonts[font.family]||!window.FontFace||!document.fonts)return Promise.resolve();
            var face=new window.FontFace(font.family,'url("'+font.data+'")');
            return face.load().then(function(loaded){if(disposed)return;document.fonts.add(loaded);loadedFonts[font.family]=loaded;}).catch(function(){throw new Error('This font could not be loaded. Choose another valid font file.');});
        }
        function uploadCardFont(event,target){
            var file=event.target.files&&event.target.files[0];event.target.value='';if(!file)return Promise.resolve();
            var format=(file.name.split('.').pop()||'').toLowerCase();
            if(['ttf','otf','woff','woff2'].indexOf(format)<0||file.size>262144||file.size<48){data.error='Choose a TTF, OTF, WOFF or WOFF2 font up to 256 KB. WOFF2 usually produces the smallest card.';return Promise.resolve();}
            data.fontBusy=true;data.error='';
            return new Promise(function(resolve,reject){var reader=new FileReader();reader.onerror=function(){reject(new Error('The font file could not be read.'));};reader.onload=function(){
                try{var base64=String(reader.result).split(',')[1],magic=atob(base64).slice(0,4),expected={ttf:'\u0000\u0001\u0000\u0000',otf:'OTTO',woff:'wOFF',woff2:'wOF2'}[format];if(magic!==expected)throw new Error('The file contents do not match this font format.');
                    var font={name:file.name.replace(/\.[^.]+$/,'').replace(/[_-]+/g,' ').slice(0,80)||'Custom font',format:format,data:'data:font/'+format+';base64,'+base64,bytes:file.size,family:'dv-'+randomKey().slice(0,24),systemId:''};
                    registerFont(font).then(function(){resolve(font);},reject);
                }catch(e){reject(e);}
            };reader.readAsDataURL(file);}).then(function(font){if(disposed)return;if(target==='system'){data.pendingSystemFont=font;data.systemFontName=font.name;}else{rememberDesign();data.templateForm.design.customFont=font;data.templateForm.design.font='custom';data.notice='Font attached. Save the template to keep it.';}}).catch(function(e){data.error=errorMessage(e);}).then(function(){data.fontBusy=false;});
        }
        function selectCardFont(value,target){
            var design=target==='event'?data.form.design:data.templateForm.design;if(target!=='event')rememberDesign();
            if(value.indexOf('system:')!==0){design.font=value;return Promise.resolve();}
            data.fontBusy=true;
            return work(call('events','SystemFont',{fontId:value.slice(7)}).then(function(r){return registerFont(r.font).then(function(){return r.font;});}),function(font){if(disposed)return;design.customFont=clone(font);design.font='custom';}).then(function(){data.fontBusy=false;});
        }
        function removeCardFont(){rememberDesign();data.templateForm.design.font='serif';data.templateForm.design.customFont=null;}
        function mergeFontSettings(settings){data.adminSettings.revision=settings.revision;data.adminSettings.fonts=settings.fonts;data.systemFonts=clone((settings.fonts||[]).filter(function(f){return f.active;}));}
        function saveSystemFont(){
            if(!data.pendingSystemFont||data.fontBusy||data.busy)return Promise.resolve();var font=clone(data.pendingSystemFont);font.name=data.systemFontName;
            return work(call('events','SaveAdminSettings',{section:'fonts',revision:data.adminSettings.revision,action:'upload',font:font}),function(settings){mergeFontSettings(settings);data.pendingSystemFont=null;data.systemFontName='';data.notice='System font uploaded and available to template creators.';});
        }
        function toggleSystemFont(font){return work(call('events','SaveAdminSettings',{section:'fonts',revision:data.adminSettings.revision,action:'toggle',fontId:font.id,active:!font.active}),function(settings){mergeFontSettings(settings);data.notice='System font availability updated. Existing cards keep their embedded font.';});}
        function clearCardImage(target,key){setCardImage(target,key,'');}
        function fitCardImage(image){
            var width=image.naturalWidth||image.width,height=image.naturalHeight||image.height;
            if(!isFinite(width)||!isFinite(height)||width<1||height<1)throw Error('The image has invalid dimensions. Choose a valid JPEG, PNG or WebP file.');
            var canvas=document.createElement('canvas'),context=canvas.getContext('2d');
            if(!context)throw Error('Your browser could not prepare this image. Refresh the page and try again.');
            var edge=Math.min(900,Math.max(width,height)),qualities=[0.85,0.7,0.55,0.4];
            for(var step=0;step<32;step++){
                var scale=Math.min(1,edge/width,edge/height);
                canvas.width=Math.max(1,Math.round(width*scale));canvas.height=Math.max(1,Math.round(height*scale));
                context.imageSmoothingEnabled=true;context.imageSmoothingQuality='high';
                context.drawImage(image,0,0,canvas.width,canvas.height);
                for(var q=0;q<qualities.length;q++){
                    var value=canvas.toDataURL('image/webp',qualities[q]);
                    if(!/^data:image\/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value))throw Error('Your browser could not encode this image. Try a JPEG, PNG or WebP file.');
                    if(value.length<=100000)return value;
                    // Unsupported WebP encoders return PNG; its quality argument has no effect.
                    if(value.indexOf('data:image/png;')===0)break;
                }
                if(edge===1)break;edge=Math.max(1,Math.floor(edge*0.78));
            }
            throw Error('Your browser could not prepare this image for the card. Try saving it as a new JPEG, PNG or WebP file.');
        }
        function prepareCardImage(file){
            return new Promise(function(resolve,reject){var reader=new FileReader();
                reader.onerror=function(){reject(Error('The image could not be read. Choose another file.'));};
                reader.onload=function(){var image=new Image();image.onerror=function(){reject(Error('The image could not be opened. Choose another valid image.'));};image.onload=function(){try{resolve(fitCardImage(image));}catch(e){reject(e);}};image.src=reader.result;};
                reader.readAsDataURL(file);
            });
        }
        function uploadCardImage(event,target,key){
            var file=event.target.files&&event.target.files[0];event.target.value='';if(!file||data.imageBusy)return Promise.resolve();
            if(['image/jpeg','image/png','image/webp'].indexOf(file.type)<0||file.size>10000000){data.error='Choose a JPEG, PNG or WebP image under 10 MB.';return Promise.resolve();}
            data.imageBusy=true;data.error='';data.notice='';
            return prepareCardImage(file).then(function(value){if(disposed)return;setCardImage(target,key,value);data.notice='Image optimized and added. Your preview is up to date.';})
                .catch(function(e){if(!disposed)data.error=errorMessage(e);})
                .then(function(){data.imageBusy=false;});
        }
        function chooseLibraryImage(target,key){
            if(disposed||data.imageBusy||data.libraryLoading||data.fontBusy||data.busy)return Promise.resolve();
            // Keep the intended document/layer even if selection changes while the picker is open.
            var form=target==='event'?data.form:data.templateForm, design=form.design, builder=form.builder;
            data.libraryLoading=true;data.error='';
            return new Promise(function(resolve,reject){
                if(typeof exports.getAppComponent!=='function'){reject(Error('Asset Library is unavailable.'));return;}
                exports.getAppComponent('asset-library','asset-picker',function(picker){
                    if(disposed){resolve();return;}
                    if(!picker||picker.error||typeof picker.open!=='function'){reject(Error('Asset Library is unavailable. Refresh the app and try again.'));return;}
                    resolve(Promise.resolve().then(function(){return picker.open({title:'Choose an image for your card'},function(asset){
                        if(disposed||data.imageBusy)return Promise.resolve();
                        data.imageBusy=true;data.error='';data.notice='';
                        return Promise.resolve().then(function(){
                            var url=new URL(asset.downloadUrl,location.href);
                            if(url.origin!==location.origin||url.username||url.password||!/\/components\/asset-library\/api\/service\/Download$/.test(url.pathname))throw Error('The library returned an invalid download link.');
                            // Download the acquired original, never the watermarked public preview.
                            return fetch(url.href,{credentials:'same-origin',redirect:'error'});
                        }).then(function(response){
                            if(!response.ok)throw Error('The library image could not be downloaded. Reopen Asset Library and try again.');
                            var length=Number(response.headers.get('Content-Length')||0);
                            if(length>20971520)throw Error('Choose a library image up to 20 MB.');
                            return response.blob();
                        }).then(function(blob){
                            if(['image/png','image/jpeg','image/webp','image/svg+xml'].indexOf(blob.type)<0||blob.type!==asset.mimeType||!blob.size||blob.size>20971520)throw Error('Choose a valid SVG, PNG, JPEG or WebP library image up to 20 MB.');
                            // SVG is decoded as an image and rasterized for the existing embedded card format.
                            return prepareCardImage(blob);
                        }).then(function(value){
                            if(disposed)return;
                            var current=target==='event'?data.form:data.templateForm;
                            if(current!==form||current.design!==design||current.builder!==builder)throw Error('The card changed while the image was loading. Choose the image again.');
                            if(target==='art'){
                                var Art=window.DavvagCardArt;
                                if(!builder||builder.version!==2)throw Error('Open the advanced canvas before adding this image.');
                                var candidate=clone(builder),node;
                                if(key){
                                    var row=artRows(false).filter(function(r){return r.node.id===key;})[0];
                                    if(!row||row.node.tag!=='image'||artLocked(row.node))throw Error('Select an unlocked image layer and try again.');
                                    node=Art.flatten(candidate.nodes).filter(function(r){return r.node.id===key;})[0].node;
                                }else{node=Art.create('image',builder.canvas,design.accent);candidate.nodes.push(node);}
                                node.props.href=value;node.label=String(asset.title||'Library image').slice(0,80);
                                Art.normalise(candidate); // Check the combined card budget before making any change.
                                rememberDesign();
                                if(key){row.node.props=Object.assign({},row.node.props,{href:value});artRefresh();}
                                else{builder.nodes.push(node);artSelect(node);}
                            }else{
                                if(['cover','backgroundImage','iconImage'].indexOf(key)<0&&!(target==='template'&&key==='thumbnail'))throw Error('Choose a card image field.');
                                if(target==='template')rememberDesign();
                                setCardImage(target,key,value);
                            }
                            data.notice='Library image added to your card.'+(asset.mimeType==='image/svg+xml'?' SVG was converted to an embedded image.':'');
                        }).catch(function(e){if(!disposed)data.error=errorMessage(e);}).then(function(){data.imageBusy=false;});
                    });}));
                });
            }).then(function(handle){if(disposed){if(handle)handle.close(true);}else libraryPicker=handle;})
                .catch(function(e){if(!disposed)data.error=errorMessage(e);})
                .then(function(){data.libraryLoading=false;});
        }
        function scrollToActivity(name){var el=document.getElementById('de-activity-'+name);if(el){el.scrollIntoView({behavior:'smooth',block:'start'});var heading=el.querySelector('h2');if(heading){heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true});}}}
        function canSendInvites(){return !!(data.event&&data.event.publishedRevision&&['published','closed'].indexOf(data.event.status)>=0);}
        function setInviteValue(key,id,value){if(vm&&vm.$set)vm.$set(data[key],id,value);else data[key][id]=value;}
        function inviteCards(){var greeting=data.form.contentType==='greeting',event=data.event||{};return (greeting?event.greetingRecipients||[]:event.parties||[]).map(function(r){var jobs=(event.jobs||[]).filter(function(j){return j.reference===r.id&&j.type===(greeting?'greeting_email':'email');}),delivery=r.delivery||'not_sent';if(jobs.length){var status=jobs[jobs.length-1].status;if(status==='done'){if(delivery==='not_sent'||delivery==='queued')delivery='submitted';}else delivery=status||delivery;}if(data.inviteQueued[r.id])delivery='queued';return {id:r.id,name:greeting?r.name:r.label,email:r.email||'',emailConsent:!!r.emailConsent,delivery:delivery,source:r};});}
        function readyInvites(){return inviteCards().filter(function(r){return r.email&&r.emailConsent&&r.delivery==='not_sent';});}
        function inviteDeliveryLabel(value){return {not_sent:'Not sent',queued:'Queued',running:'Sending',sent:'Sent',submitted:'Submitted',failed:'Needs attention',uncertain:'Delivery unconfirmed',cancelled:'Cancelled'}[value]||String(value).replace(/_/g,' ');}
        function openInvite(r){if(data.busy)return;if(data.form.contentType!=='greeting'){openGuest();return;}editGreetingRecipient(r);showInviteModal('add');}
        function previewInvite(r){data.greetingPreviewId=r?r.id:'';showInviteModal('preview');}
        function showInviteModal(kind){inviteReturnFocus=document.activeElement;data.error='';data.inviteModal=kind;focusDialog('de-invite-dialog');}
        function closeInviteModal(force){if(data.busy&&force!==true)return;data.inviteModal='';restoreDialogFocus(inviteReturnFocus);}
        function focusDialog(id){setTimeout(function(){if(disposed)return;var dialog=document.getElementById(id);if(dialog){var field=dialog.querySelector('input,textarea');(field||dialog).focus();}},0);}
        function restoreDialogFocus(el){setTimeout(function(){if(!disposed&&el&&el.isConnected!==false&&el.focus)el.focus();},0);}
        function dialogKeys(e,id,close){if(e.key==='Escape'){e.preventDefault();close();return;}if(e.key!=='Tab')return;var dialog=document.getElementById(id);if(!dialog)return;var items=dialog.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),a[href],summary');if(!items.length){e.preventDefault();dialog.focus();return;}var first=items[0],last=items[items.length-1];if(e.shiftKey&&(document.activeElement===first||document.activeElement===dialog)){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}
        function inviteModalKeys(e){dialogKeys(e,'de-invite-dialog',closeInviteModal);}
        function openShare(title,help){shareReturnFocus=document.activeElement;data.shareTitle=title;data.shareHelp=help;data.shareOpen=true;focusDialog('de-share-dialog');}
        function closeShare(){var wasOpen=data.shareOpen;data.shareOpen=false;data.link='';data.qr='';if(wasOpen)restoreDialogFocus(shareReturnFocus);}
        function shareKeys(e){dialogKeys(e,'de-share-dialog',closeShare);}
        function invitePrivateLink(r){if(data.form.contentType==='greeting')return greetingRecipientLink(r.source,false);return rotateLink(r.id);}
        function sendInviteCard(r){if(data.form.contentType==='greeting')return queueGreeting(r.source);return sendInvite(r.id);}
        function openSendAll(){if(data.busy||!canSendInvites()||!readyInvites().length)return;data.batchResult=null;data.batchProgress=0;data.batchTotal=readyInvites().length;showInviteModal('send');}
        function sendAllInvites(){
            if(data.busy||data.inviteModal!=='send'||!canSendInvites())return;
            var rows=readyInvites().slice(),greeting=data.form.contentType==='greeting',queued=0,failed=0;if(!rows.length)return;
            data.batchTotal=rows.length;data.batchProgress=0;
            // Keep sends sequential: greeting mutations require the latest aggregate revision.
            var chain=Promise.resolve();rows.forEach(function(r){chain=chain.then(function(){if(disposed)return;var operation=inviteOperations[r.id]||(inviteOperations[r.id]=randomKey()),input={operation:operation,revision:data.revision};input[greeting?'recipientId':'partyId']=r.id;setInviteValue('inviteErrors',r.id,'');
                // Bulk sends never authorize a resend or rotate an already-submitted invitation.
                return call(greeting?'events':'guests',greeting?'QueueGreeting':'QueueInvitation',input).then(function(reply){if(reply.revision!=null){data.revision=reply.revision;data.event.revision=reply.revision;}if(greeting)data.event.greetingRecipients=reply.recipients;setInviteValue('inviteQueued',r.id,true);delete inviteOperations[r.id];queued++;}).catch(function(e){failed++;setInviteValue('inviteErrors',r.id,errorMessage(e));}).then(function(){data.batchProgress++;});
            });});return work(chain,function(){data.batchResult={queued:queued,failed:failed};data.notice=queued+' invitation'+(queued===1?'':'s')+' queued'+(failed?'; '+failed+' need attention.':'.');});
        }
        function applyRecipientEvent(e){data.inviteQueued={};data.event=e;data.revision=e.revision;}
        function editGreetingRecipient(r){data.recipientForm=r?{recipientId:r.id,name:r.name,email:r.email,emailConsent:r.emailConsent,useMainMessage:r.useMainMessage,message:r.message}: {recipientId:'',name:'',email:'',emailConsent:false,useMainMessage:true,message:''};}
        function saveGreetingRecipient(){if(data.busy||!data.event)return;var input=clone(data.recipientForm);input.revision=data.revision;return work(call('events','SaveGreetingRecipient',input),function(r){applyRecipientEvent(r.event);data.greetingPreviewId=r.saved.recipient.id;editGreetingRecipient(null);closeInviteModal(true);data.notice='Recipient saved. You can add another person to this greeting.';});}
        function removeGreetingRecipient(r){if(data.busy||!window.confirm('Remove '+r.name+' and revoke their greeting links?'))return;return work(call('events','SaveGreetingRecipient',{recipientId:r.id,remove:true,revision:data.revision}),function(reply){applyRecipientEvent(reply.event);if(data.greetingPreviewId===r.id)data.greetingPreviewId='';if(data.recipientForm.recipientId===r.id)editGreetingRecipient(null);data.link='';data.qr='';closeShare();data.notice='Recipient removed and personal links revoked.';});}
        function greetingRecipientLink(r,revoke){if(data.busy)return;return work(call('events','GreetingRecipientLink',{recipientId:r.id,revokeOnly:!!revoke,revision:data.revision}),function(reply){data.revision=reply.revision;data.event.revision=reply.revision;data.link=reply.url||'';data.qr='';if(reply.url){showQr(reply.url);openShare('Private link for '+r.name,'Share this link only with '+r.name+'.');}else closeShare();data.notice=revoke?'Personal greeting links revoked.':'Personal greeting link for '+r.name+'. This is the same link used in email; opening it again keeps it unchanged.';});}
        function queueGreeting(r){if(data.busy||!window.confirm('Email this personal greeting to '+r.name+' at '+r.email+'?'))return;return work(eventMail('events','QueueGreeting',{recipientId:r.id,operation:data.operation,revision:data.revision}),function(reply){data.revision=reply.revision;data.event.revision=reply.revision;data.event.greetingRecipients=reply.recipients;data.operation=randomKey();data.link='';data.qr='';data.notice='Greeting queued for '+r.name+'. Check Notifications for review and delivery status.';});}
        function greetingCard(r){var f=clone(data.event.published||data.form),t=f.templateSnapshot||selectedTemplate();f.recipient=r.name;f.hosts=f.sender||f.hosts;f.personalizedGreeting=true;if(!r.useMainMessage)f.message=r.message;return cardDocument(t,f,f.design||{},true);}
        function downloadGreetingRecipient(r){download((r.name||'greeting').replace(/[^a-zA-Z0-9_-]/g,'-')+'-greeting.html',greetingCard(r),'text/html');}
        function saveEvent() { if(data.imageBusy || data.fontBusy || data.busy)return; var input = clone(data.form);if(screen==='editor'){input.localStart=data.pickerDates.start;input.localEnd=data.pickerDates.end;input.localRsvpDeadline=data.pickerDates.rsvpDeadline;delete input.templateSnapshot;}if (eventId) input.revision = data.revision; return work(call('events', 'SaveEvent', input), function (e) {data.inviteQueued={};data.event = e; data.revision = e.revision; data.form=clone(e.draft||data.form);if(data.form.design)data.form.design=normalDesign(data.form.design);if(screen==='editor')hydrateDates();data.notice = 'Your invitation draft is saved.';if(!eventId){eventId=e.id;data.eventId=e.id;query.set('eventId',e.id);history.replaceState(null,'',location.pathname+location.search+location.hash.split('?')[0]+'?'+query.toString());}if(screen==='editor')data.editorStep='review'; }); }

        function transition(status) { if (['cancelled', 'archived'].indexOf(status) >= 0 && !window.confirm('Set this event to ' + status + '? Guest actions may close immediately.')) return; work(call('events', 'Transition', { status: status, revision: data.revision }), function (e) {data.inviteQueued={};data.event = e; data.revision = e.revision; data.notice = 'Event is ' + e.status + '.'; }); }
        function moveSection(index, by) { var list = data.form.design.sections; var target = index + by; if (target >= 0 && target < list.length) { var item = list.splice(index, 1)[0]; list.splice(target, 0, item); } }
        function preview() { work(call('events', 'Preview'), function (r) { data.form = r.invitation; data.notice = 'Private draft preview. Guests continue to see the last publication.'; var el = document.querySelector('.de-preview'); if (el) el.scrollIntoView({ behavior: 'smooth' }); }); }
        function loadGuests() { return call('guests', 'Guests').then(function (r) { data.event.parties = r.parties; data.guests = r.guests; data.event.guests=r.guests;data.tables=r.tables||data.event.tables||[];data.assignments=r.assignments||data.event.assignments||[];data.event.tables=data.tables;data.event.assignments=data.assignments;data.event.tickets=r.tickets||data.event.tickets||[];data.event.checkins=r.checkins||data.event.checkins||[];data.guestAdmissions=r.admissions||[]; data.revision = r.revision;data.event.revision=r.revision; }); }
        function addParty() {if(data.busy)return; var input = clone(data.partyForm); input.names = input.names.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);if(!input.names.length||input.names.length>20){data.error='Enter one to twenty guest names, one per line.';return;} input.label = input.names[0]; input.revision = data.revision;return work(call('guests', 'AddParty', input), function () {return loadGuests().then(function(){data.guestSearch='';closeGuestModal(true);data.notice='Guest'+(input.names.length===1?'':'s')+' added to your list.';});}); }
        function selectParty() { var id = data.selectedParty; var p = (data.event.parties || []).filter(function (p) { return p.id === id; })[0]; data.party = p ? { id: p.id, label: p.label, maxAttendees: p.maxAttendees, attendees: clone(data.guests.filter(function (g) { return g.partyId === id; })) } : null; }
        function respondParty() {if(data.busy||!data.party)return;return work(call('guests', 'Respond', { partyId: data.party.id, attendees: data.party.attendees, revision: data.revision }), function () {return loadGuests().then(function(){closeGuestModal(true);data.notice='Guest response saved.';});}); }
        function rotateLink(id) {if(data.busy)return;return work(call('guests', 'RotateInvitation', { partyId: id }), function (r) {if(r.revision!=null){data.revision=r.revision;data.event.revision=r.revision;} data.link = r.url; data.notice = r.warning || ''; showQr(r.url);var party=(data.event.parties||[]).filter(function(p){return p.id===id;})[0];openShare('Private link for '+(party?party.label:'your guest'),'Share this link only with the people on this invite.'); }); }
        function revokeLink(id) {if(data.busy)return;return work(call('guests', 'RotateInvitation', { partyId: id, revokeOnly: true }), function (reply) {if(reply.revision!=null){data.revision=reply.revision;data.event.revision=reply.revision;}data.link='';data.qr='';closeShare();data.notice = 'Invitation access revoked.'; }); }
        function sendInvite(id) {if(data.busy)return;return work(eventMail('guests', 'QueueInvitation', { partyId: id, operation: randomKey() }), function (reply) {if(reply.revision!=null){data.revision=reply.revision;data.event.revision=reply.revision;}setInviteValue('inviteQueued',id,true);data.notice = 'Invitation queued. Check Notifications for review and delivery status.'; }); }
        function readCsv(ev) {
            var f=ev.target.files&&ev.target.files[0];ev.target.value='';if(!f||data.importReading)return Promise.resolve();data.importPreview=null;data.error='';data.csv='';data.importFileName='';
            var excel=/\.xlsx$/i.test(f.name),csv=/\.csv$/i.test(f.name);
            if(!excel&&!csv){data.error='Choose a CSV or Excel .xlsx file. Save older .xls files as .xlsx or CSV first.';return Promise.resolve();}
            if(f.size>(excel?2097152:250000)){data.error=excel?'Choose an Excel workbook up to 2 MB.':'Choose a CSV file up to 250 KB.';return Promise.resolve();}
            data.importReading=true;data.csv='';data.importFileName='';
            return new Promise(function(resolve,reject){var reader=new FileReader();reader.onerror=function(){reject(Error('The guest file could not be read. Please choose it again.'));};reader.onload=function(){resolve(reader.result);};if(excel)reader.readAsArrayBuffer(f);else reader.readAsText(f);})
                .then(function(value){if(excel){if(!window.DavvagGuestImport)throw Error('Excel import did not load. Refresh this page or use CSV.');return window.DavvagGuestImport.fromXlsx(value);}return String(value);})
                .then(function(value){if(disposed)return;data.csv=value;data.importFileName=f.name;})
                .catch(function(e){if(!disposed)data.error=errorMessage(e);})
                .then(function(){data.importReading=false;});
        }
        function previewImport() {if(data.busy||data.importReading)return;data.importPreview=null;return work(call('guests', 'PreviewImport', { csv: data.csv, duplicatePolicy: data.duplicatePolicy }), function (r) { data.importPreview = r; }); }
        function applyImport() {if(data.busy||data.importReading||!data.importPreview||!data.importPreview.valid||!data.importPreview.rows.length)return;return work(call('guests', 'ApplyImport', { csv: data.csv, duplicatePolicy: data.duplicatePolicy, confirmed: true }), function (r) {return loadGuests().then(function(){data.guestSearch='';data.importPreview=null;closeGuestModal(true);data.notice=r.imported+' guest'+(r.imported===1?'':'s')+' imported.';});}); }
        function downloadGuestTemplate(){download('guest-import-template.csv','\uFEFFname,email,whatsapp,group,vip,plusOnes,emailConsent\r\nAlex Morgan,alex@example.invalid,94771234567,Friends,0,0,1\r\nJamie Lee,,,Family,1,1,0\r\n','text/csv;charset=utf-8');}
        function guestCards(){
            var parties=Object.create(null),seats=Object.create(null),tickets=Object.create(null),checkins=Object.create(null),admissions=Object.create(null),event=data.event||{};
            (event.parties||[]).forEach(function(p){parties[p.id]=p;});
            data.tables.forEach(function(t){t.seats.forEach(function(seat){seats[seat.id]={table:tableTitle(t),seat:seat.label,accessible:seat.accessible};});});
            (event.tickets||[]).forEach(function(t){if(!tickets[t.guestId]||t.status==='issued')tickets[t.guestId]=t;});
            (event.checkins||[]).forEach(function(c){if(!c.reversedAt)checkins[c.guestId]=c;});
            data.guestAdmissions.forEach(function(a){admissions[a.guestId]=a;});
            var assigned=Object.create(null);data.assignments.forEach(function(a){if(seats[a.seatId])assigned[a.guestId]=seats[a.seatId];});
            return data.guests.map(function(g){var p=parties[g.partyId]||{},seat=assigned[g.id],ticket=tickets[g.id],admission=admissions[g.id],checkin=checkins[g.id];var card={guest:g,party:p,seat:seat,ticket:ticket,admission:admission,checkin:checkin};card.search=[g.name,g.rsvp,g.group,p.label,p.email,p.whatsapp,p.delivery,g.dietary,g.accessibility,g.vip?'vip':'',g.accessible?'accessible':'',seat?seat.table+' seat '+seat.seat:'',checkin?'checked in':''].join(' ').toLowerCase();return card;});
        }
        function showGuestModal(kind){guestReturnFocus=document.activeElement;data.guestModal=kind;data.error='';setTimeout(function(){if(disposed)return;var dialog=document.getElementById('de-guest-dialog');if(dialog){var field=dialog.querySelector('textarea,input,select');(kind==='import'?dialog:field||dialog).focus();}},0);}
        function openGuest(){data.partyForm={names:'',email:'',whatsapp:'',group:'',vip:false,plusOnes:0,emailConsent:false};showGuestModal('add');}
        function openGuestImport(){data.csv='';data.importFileName='';data.importPreview=null;data.duplicatePolicy='reject';showGuestModal('import');}
        function openGuestResponse(id){data.selectedParty=id;selectParty();if(data.party)showGuestModal('response');}
        function closeGuestModal(force){if((data.busy||data.importReading)&&force!==true)return;data.guestModal='';var focus=guestReturnFocus;setTimeout(function(){if(!disposed&&!data.guestModal&&focus&&focus.isConnected!==false&&focus.focus)focus.focus();},0);}
        function guestModalKeys(e){if(e.key==='Escape'){e.preventDefault();closeGuestModal();return;}if(e.key!=='Tab')return;var dialog=document.getElementById('de-guest-dialog');if(!dialog)return;var items=dialog.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),a[href]');if(!items.length){e.preventDefault();dialog.focus();return;}var first=items[0],last=items[items.length-1];if(e.shiftKey&&(document.activeElement===first||document.activeElement===dialog)){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}
        function download(name, text, mime) { var url = URL.createObjectURL(new Blob([text], { type: mime })); var a = document.createElement('a'); a.href = url; a.download = name; a.click(); setTimeout(function () { URL.revokeObjectURL(url); }, 1000); }
        function reportEmailLabel(status){return {not_sent:'Not sent',queued:'Queued / retrying',processing:'Sending / deferred',pending_review:'Pending review',sent:'Sent (provider accepted)',delivered:'Delivered',bounced:'Bounced',complaint:'Complaint',failed:'Failed / rejected',blocked:'Blocked',suppressed:'Suppressed',cancelled:'Cancelled',expired:'Expired',uncertain:'Uncertain',unavailable:'Status unavailable'}[status]||status;}
        function reportRecipients(){var query=data.reportSearch.trim().toLowerCase();return ((data.report&&data.report.engagement&&data.report.engagement.recipients)||[]).filter(function(r){return (!query||(r.name+' '+r.email+' '+r.guests.join(' ')).toLowerCase().indexOf(query)>=0)&&(data.reportOpenFilter==='all'||(data.reportOpenFilter==='opened'?r.opened:!r.opened));});}
        function exportEngagement(){if(!data.report||!data.report.engagement)return;var rows=[['Recipient / party','Guests','Email','Card status','Open count','First opened (UTC)','Last opened (UTC)','Latest email status','Email messages','Email record time (UTC)','Email detail']];data.report.engagement.recipients.forEach(function(r){rows.push([r.name,r.guests.join('; '),r.email,r.opened?'Opened':'No recorded open',r.openCount,r.firstOpenedAt||'',r.lastOpenedAt||'',reportEmailLabel(r.emailStatus),r.emailCount,r.emailAt||'',r.emailReason]);});function cell(value){var text=String(value);if(/^[\s]*[=+@\-\t\r]/.test(text))text="'"+text;return '"'+text.replace(/"/g,'""')+'"';}download('event-recipient-report.csv','\uFEFF'+rows.map(function(row){return row.map(cell).join(',');}).join('\r\n'),'text/csv;charset=utf-8');}
        function exportCsv() { work(call('guests', 'Export'), function (r) { download(r.filename, r.csv, 'text/csv;charset=utf-8'); }); }
        function loadPlan() {return call('seating','Plan').then(function(r){data.tables=r.tables;data.assignments=r.assignments;data.guests=r.guests;data.sections=r.sections||[];data.groupRules=r.groups||[];data.nextTableNumber=r.nextTableNumber||1;data.revision=r.revision;data.layoutRevision=r.layoutRevision;if(data.activeSection&&data.activeSection!=='__none'&&!data.sections.some(function(s){return s.id===data.activeSection;}))data.activeSection='';if(!data.tables.some(function(t){return t.id===data.selectedTableId;}))data.selectedTableId=visibleTables()[0]?visibleTables()[0].id:'';if(data.event&&data.event.summary)data.event.summary.seated=data.assignments.length;});}
        function visibleTables(){return data.tables.filter(function(t){return !data.activeSection||(data.activeSection==='__none'?!t.sectionId:t.sectionId===data.activeSection);});}
        function selectSection(id){data.activeSection=id;data.selectedTableId=visibleTables()[0]?visibleTables()[0].id:'';fitPlan();}
        function selectTable(t){data.selectedTableId=t.id;}
        function tableTitle(t){if(t.shape==='theatre')return t.label;var n=t.number||'';var base=n?'Table '+n:t.label;return n&&t.label&&!new RegExp('^(table\\s*)?'+n+'$','i').test(t.label)?base+' - '+t.label:base;}
        function shapeName(value){return {round:'Round',oval:'Oval',square:'Square',rectangle:'Rectangle',theatre:'Numbered seats'}[value]||value;}
        function sectionName(id){var section=data.sections.filter(function(s){return s.id===id;})[0];return section?section.label:'';}
        function seatAssignment(id){return data.assignments.filter(function(a){return a.seatId===id;})[0]||null;}
        function selectedCount(t){return t.seats.filter(function(s){return !!seatAssignment(s.id);}).length;}
        function guestGroups(){var groups=Object.create(null);data.groupRules.forEach(function(g){groups[g.label.toLowerCase()]=Object.assign({},g,{members:0,unseated:0});});data.guests.forEach(function(g){if(!g.group)return;var key=g.group.toLowerCase();if(!groups[key])groups[key]={id:null,label:g.group,color:'#53765e',sectionId:'',keepTogether:true,members:0,unseated:0};groups[key].members++;if(g.rsvp==='Attending'&&!data.assignments.some(function(a){return a.guestId===g.id;}))groups[key].unseated++;});return Object.keys(groups).sort().map(function(key){return groups[key];});}
        function groupMemberCount(g){return data.guests.filter(function(guest){return guest.group.toLowerCase()===g.label.toLowerCase();}).length;}
        function seatColour(id){var a=seatAssignment(id),guest=a&&data.guests.filter(function(g){return g.id===a.guestId;})[0];if(!guest)return 'var(--de-bg)';var rule=data.groupRules.filter(function(g){return g.label.toLowerCase()===guest.group.toLowerCase();})[0];return rule?rule.color:'var(--de-accent)';}
        function rowWidth(t){return Math.max(110,t.capacity*48+18);}
        function seatPoint(t,index){if(t.shape==='theatre')return {x:(index-(t.capacity-1)/2)*48,y:0};var angle=-Math.PI/2+index*2*Math.PI/t.capacity,r=Math.max(112,t.capacity*7.5),x=Math.cos(angle),y=Math.sin(angle);if(t.shape==='square'||t.shape==='rectangle'){var scale=Math.max(Math.abs(x),Math.abs(y));x/=scale;y/=scale;}return {x:Math.round(x*(r+(t.shape==='oval'||t.shape==='rectangle'?44:0))),y:Math.round(y*r)};}
        function tableBounds(t){
            var row=t.shape==='theatre',rx=row?rowWidth(t)/2:t.shape==='oval'?112:t.shape==='rectangle'?115:t.shape==='square'?75:70;
            var ry=row?40:t.shape==='rectangle'?65:t.shape==='square'?75:70,left=-rx,right=rx,top=row?-100:-ry,bottom=ry;
            t.seats.forEach(function(seat,index){var point=seatPoint(t,index);left=Math.min(left,point.x-25);right=Math.max(right,point.x+25);top=Math.min(top,point.y-25);bottom=Math.max(bottom,point.y+25);});
            var angle=(t.rotation||0)*Math.PI/180,c=Math.cos(angle),sn=Math.sin(angle),xs=[],ys=[];
            [[left,top],[right,top],[right,bottom],[left,bottom]].forEach(function(p){xs.push(t.x+p[0]*c-p[1]*sn);ys.push(t.y+p[0]*sn+p[1]*c);});
            return {x:Math.min.apply(Math,xs),y:Math.min.apply(Math,ys),width:Math.max.apply(Math,xs)-Math.min.apply(Math,xs),height:Math.max.apply(Math,ys)-Math.min.apply(Math,ys)};
        }
        function planBox(){
            var tables=visibleTables();if(!tables.length)return '0 0 600 400';
            var left=Infinity,top=Infinity,right=-Infinity,bottom=-Infinity;
            tables.forEach(function(t){var b=tableBounds(t);left=Math.min(left,b.x);top=Math.min(top,b.y);right=Math.max(right,b.x+b.width);bottom=Math.max(bottom,b.y+b.height);});
            sectionAreas().forEach(function(a){left=Math.min(left,a.x);top=Math.min(top,a.y);right=Math.max(right,a.x+a.width);bottom=Math.max(bottom,a.y+a.height);});
            var width=Math.max(360,right-left+96),height=Math.max(300,bottom-top+96);
            return [Math.floor((left+right-width)/2),Math.floor((top+bottom-height)/2),Math.ceil(width),Math.ceil(height)].join(' ');
        }
        function centerPlan(){setTimeout(function(){var panel=document.querySelector('.de-seating-plan-panel .de-new-plan-scroll');if(panel){panel.scrollLeft=Math.max(0,(panel.scrollWidth-panel.clientWidth)/2);panel.scrollTop=Math.max(0,(panel.scrollHeight-panel.clientHeight)/2);}},0);}
        function fitPlan(){data.zoom=1;centerPlan();}
        function planKeys(e){if(!data.planExpanded||data.seatingModal)return;if(e.key==='Escape'){e.preventDefault();togglePlanExpanded();return;}if(e.key==='Tab'){var panel=document.querySelector('.de-seating-plan-panel');if(!panel)return;var items=panel.querySelectorAll('button:not([disabled]),input:not([disabled]),[tabindex="0"]');if(!items.length)return;var first=items[0],last=items[items.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}}
        function togglePlanExpanded(){data.planExpanded=!data.planExpanded;if(data.planExpanded){planReturnFocus=document.activeElement;document.addEventListener('keydown',planKeys);setTimeout(function(){var button=document.querySelector('.de-plan-expand');if(button)button.focus();},0);}else{document.removeEventListener('keydown',planKeys);if(planReturnFocus&&planReturnFocus.focus)planReturnFocus.focus();}fitPlan();}
        function sectionAreas(){return data.sections.filter(function(section){return !data.activeSection||data.activeSection===section.id;}).map(function(section){var tables=data.tables.filter(function(t){return t.sectionId===section.id;});if(!tables.length)return null;var x=Infinity,y=Infinity,right=0,bottom=0;tables.forEach(function(t){var b=tableBounds(t);x=Math.min(x,b.x);y=Math.min(y,b.y);right=Math.max(right,b.x+b.width);bottom=Math.max(bottom,b.y+b.height);});return {id:section.id,label:section.label,color:section.color,x:Math.max(0,x-35),y:Math.max(0,y-65),width:right-x+70,height:bottom-y+105};}).filter(Boolean);}
        function modalKeys(e){if(!data.seatingModal)return;if(e.key==='Escape'){e.preventDefault();closeSeatingModal();return;}if(e.key==='Tab'){var dialog=document.querySelector('#de-seating-dialog');if(!dialog)return;var items=dialog.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]');if(!items.length){e.preventDefault();dialog.focus();return;}var first=items[0],last=items[items.length-1];if(e.shiftKey&&(document.activeElement===first||document.activeElement===dialog)){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}}
        function showSeatingModal(type){if(!data.seatingModal)modalReturnFocus=document.activeElement;data.seatingModal=type;data.confirmSeatingDelete=false;data.error='';document.addEventListener('keydown',modalKeys);setTimeout(function(){if(disposed)return;var input=document.querySelector(type==='remove'?'#de-seating-dialog':'.de-seating-modal input,.de-seating-modal select');if(input)input.focus();},0);}
        function closeSeatingModal(force){if(data.busy&&force!==true)return;data.seatingModal='';data.confirmSeatingDelete=false;document.removeEventListener('keydown',modalKeys);if(modalReturnFocus&&modalReturnFocus.focus)modalReturnFocus.focus();}
        function openTable(){data.tableForm={tableId:null,number:data.nextTableNumber,count:1,label:'',shape:'round',capacity:8,sectionId:data.activeSection==='__none'?'':data.activeSection,x:240,y:240,rotation:0,vip:false,accessibleText:'',releaseOccupied:false,seatStart:1,seatPrefix:'',operation:randomKey()};showSeatingModal('table');}
        function openRows(){data.rowForm={rows:4,seatsPerRow:10,firstRow:'A',startNumber:1,numbering:'perRow',sectionId:data.activeSection==='__none'?'':data.activeSection,accessible:false,operation:randomKey()};showSeatingModal('rows');}
        function editTable(t){data.tableForm=Object.assign({count:1,releaseOccupied:false,seatStart:1,seatPrefix:'',operation:randomKey()},clone(t),{tableId:t.id,accessibleText:t.seats.map(function(s,i){return s.accessible?i+1:null;}).filter(Boolean).join(', ')});showSeatingModal('table');}
        function openSection(section){data.sectionForm=section?Object.assign({},clone(section),{moveToUnsectioned:false}):{id:null,label:'',color:'#54866a',moveToUnsectioned:false};showSeatingModal('section');}
        function openGroup(group){data.groupForm=group?{id:group.id||null,originalLabel:group.label,label:group.label,color:group.color||'#53765e',sectionId:group.sectionId||'',keepTogether:group.keepTogether!==false,guestIds:data.guests.filter(function(g){return g.group.toLowerCase()===group.label.toLowerCase();}).map(function(g){return g.id;})}:{id:null,originalLabel:'',label:'',color:'#53765e',sectionId:'',keepTogether:true,guestIds:[]};data.groupGuestSearch='';showSeatingModal('group');}
        function selectVisibleGroupMembers(){data.guests.filter(function(g){return !data.groupGuestSearch||g.name.toLowerCase().indexOf(data.groupGuestSearch.toLowerCase())>=0;}).forEach(function(g){if(data.groupForm.guestIds.indexOf(g.id)<0)data.groupForm.guestIds.push(g.id);});}
        function seatingMutation(input,message){if(data.busy)return Promise.resolve();if(input.layoutRevision==null)input.layoutRevision=data.layoutRevision;if(input.revision==null)input.revision=data.revision;return work(call('seating','SaveTable',input).then(function(result){closeSeatingModal(true);return loadPlan().then(function(){data.autoPlan=null;data.notice=message;return result;});}));}
        function tableInput(){var t=clone(data.tableForm);t.accessibleSeats=t.accessibleText.trim()?t.accessibleText.split(',').map(function(n){return Number(n.trim());}):[];t.action=t.tableId?'table':'addTables';if(!t.tableId)delete t.tableId;return t;}
        function saveTable(){return seatingMutation(tableInput(),data.tableForm.tableId?'Table details saved.':'Your numbered tables are ready. Select a table to assign guests.');}
        function deleteTable(){var t=data.tables.filter(function(t){return t.id===data.tableForm.tableId;})[0];if(t)requestTableRemoval(t);}
        function assignmentSeat(){for(var i=0;i<data.tables.length;i++){var table=data.tables[i];for(var j=0;j<table.seats.length;j++)if(table.seats[j].id===data.assignForm.seatId)return {table:table,seat:table.seats[j]};}return null;}
        function requestTableRemoval(t){if(!t||data.busy)return;var ids=t.seats.map(function(s){return s.id;});data.seatingRemoval={action:'removeTable',tableId:t.id,seatId:'',title:tableTitle(t),occupied:data.assignments.filter(function(a){return ids.indexOf(a.seatId)>=0;}).length,releaseOccupied:false,removesTable:true,revision:data.revision,layoutRevision:data.layoutRevision};showSeatingModal('remove');}
        function requestSeatRemoval(t,seat){if(!t||!seat||data.busy)return;data.seatingRemoval={action:'removeSeat',tableId:t.id,seatId:seat.id,title:'Seat '+seat.label+' at '+tableTitle(t),occupied:seatAssignment(seat.id)?1:0,releaseOccupied:false,removesTable:t.seats.length===1,revision:data.revision,layoutRevision:data.layoutRevision};showSeatingModal('remove');}
        function confirmSeatingRemoval(){var r=data.seatingRemoval;if(!r||data.busy||(r.occupied&&!r.releaseOccupied))return Promise.resolve();var input={action:r.action,tableId:r.tableId,releaseOccupied:r.releaseOccupied,revision:r.revision,layoutRevision:r.layoutRevision};if(r.action==='removeSeat')input.seatId=r.seatId;return seatingMutation(input,(r.removesTable?'Table or row removed.':'Seat removed.')+(r.occupied?' Its guests are back in the unseated list.':'')).then(function(result){if(result)setTimeout(function(){if(disposed)return;var button=document.querySelector('.de-seating-plan-panel .de-plan-expand');if(button)button.focus();},0);return result;});}
        function saveRows(){var input=clone(data.rowForm);input.action='addRows';return seatingMutation(input,'Your numbered seat plan is ready.');}
        function saveSection(){var input=clone(data.sectionForm);input.action='section';if(input.id)input.sectionId=input.id;delete input.id;return seatingMutation(input,'Section saved. Choose it when adding tables or seats.');}
        function deleteSection(){if(!data.confirmSeatingDelete){data.confirmSeatingDelete=true;return;}var input=clone(data.sectionForm);input.action='section';input.sectionId=input.id;input.delete=true;return seatingMutation(input,'Section removed. Its tables and rows are now Unsectioned.');}
        function saveGroup(){var input=clone(data.groupForm);input.action='group';if(input.id)input.groupId=input.id;delete input.id;return seatingMutation(input,'Guest group saved. Automatic seating will respect its preferences.');}
        function deleteGroup(){if(!data.confirmSeatingDelete){data.confirmSeatingDelete=true;return;}var input=clone(data.groupForm);input.action='group';if(input.id)input.groupId=input.id;delete input.id;input.delete=true;return seatingMutation(input,'Group removed. Guests and their existing seats were kept.');}
        function openAssignment(guest,t,seat){if(t)data.selectedTableId=t.id;var current=guest&&data.assignments.filter(function(a){return a.guestId===guest.id;})[0];if(seat){current=seatAssignment(seat.id);if(current)guest=data.guests.filter(function(g){return g.id===current.guestId;})[0];}data.assignForm={guestId:guest?guest.id:'',seatId:seat?seat.id:(current?current.seatId:''),locked:current?current.locked:false,unlock:false};showSeatingModal('assign');}
        function assign(){var input=clone(data.assignForm);input.layoutRevision=data.layoutRevision;input.revision=data.revision;return work(call('seating','Assign',input).then(function(){closeSeatingModal(true);return loadPlan().then(function(){data.autoPlan=null;data.notice=input.seatId?'Seat assigned.':'Guest is now unseated.';});}));}
        function releaseSeat(){data.assignForm.seatId='';return assign();}
        function previewAuto(){work(call('seating','AutoPreview',{allowSplit:data.allowSplit}),function(plan){data.autoPlan=plan;});}
        function applyAuto(){work(call('seating','AutoApply',{revision:data.autoPlan.revision,hash:data.autoPlan.hash}),function(r){data.autoPlan=null;data.notice=r.assigned+' guests seated. '+r.unsatisfied.length+' groups need attention.';loadPlan();});}
        function seatName(id){var a=seatAssignment(id),guest=a&&data.guests.filter(function(g){return g.id===a.guestId;})[0];return guest?guest.name+(a.locked?' - locked':''):'Available';}
        function tableDrag(event,t){if(event.button!==0||data.busy)return;data.dragPlanBox=planBox();var svg=event.currentTarget.ownerSVGElement,box=svg.getBoundingClientRect(),view=svg.viewBox.baseVal,scale=Math.min(box.width/view.width,box.height/view.height),x=t.x,y=t.y,startX=event.clientX,startY=event.clientY,moved=false;function move(e){if(Math.abs(e.clientX-startX)+Math.abs(e.clientY-startY)>5)moved=true;if(!moved)return;t.x=Math.round(Math.max(0,Math.min(10000,x+(e.clientX-startX)/scale)));t.y=Math.round(Math.max(0,Math.min(10000,y+(e.clientY-startY)/scale)));}function end(){document.removeEventListener('pointermove',move);document.removeEventListener('pointerup',end);data.selectedTableId=t.id;data.dragPlanBox='';if(!moved)return;var input=clone(t);input.tableId=t.id;input.action='table';input.accessibleSeats=t.seats.map(function(s,i){return s.accessible?i+1:null;}).filter(Boolean);input.revision=data.revision;input.layoutRevision=data.layoutRevision;work(call('seating','SaveTable',input).then(loadPlan));}document.addEventListener('pointermove',move);document.addEventListener('pointerup',end);}
        function dragGuest(ev,g){ev.dataTransfer.setData('text/plain',g.id);}
        function dropGuest(ev,seat){data.assignForm={guestId:ev.dataTransfer.getData('text/plain'),seatId:seat.id,locked:false,unlock:false};assign();}
        function loadModeration() { return call('greetings', 'Moderation').then(function (r) { data.greetings = r.greetings; data.revision = r.revision; }); }
        function moderate(g, status) { work(call('greetings', 'Moderate', { greetingId: g.id, status: status, revision: data.revision }), loadModeration); }
        function loadMedia() { return call('media', 'Queue').then(function (r) { data.media = r.media; }).then(function () { return call('oauth', 'Status').then(function (r) { data.drive = r; }).catch(function (e) { data.setupText = errorMessage(e); }); }); }
        function connectDrive() { work(call('oauth', 'Connect'), function (r) { location.assign(r.url); }); }
        function disconnectDrive() { if (window.confirm('Disconnect your Drive connection? Pending uploads will need a reconnect.')) work(call('oauth', 'Disconnect'), loadMedia); }
        function chooseFiles(ev) { Array.prototype.forEach.call(ev.target.files, function (f) { data.files.push({ file: f, operation: randomKey(), name: f.name, preview: f.type.indexOf('image/') === 0 ? URL.createObjectURL(f) : '', progress: 0, status: 'ready', uploadId: null, xhr: null }); }); }
        function uploadFiles() { if (!data.uploadForm.consent || !data.uploadForm.uploader) { data.error = 'Enter your name and agree to share these files.'; return; } data.files.forEach(function (item) { if (['ready', 'failed'].indexOf(item.status) < 0) return; var form = new FormData(); form.append('eventId', eventId); form.append('operation',item.operation); form.append('uploader', data.uploadForm.uploader); form.append('consent', '1'); form.append('file', item.file); var xhr = new XMLHttpRequest(); item.xhr = xhr; item.status = 'uploading'; xhr.open('POST', 'components/davvag-events/media/service/Upload'); xhr.setRequestHeader('X-Davvag-CSRF', data.session.csrf); xhr.upload.onprogress = function (e) { if (e.lengthComputable) item.progress = Math.round(e.loaded * 100 / e.total); }; xhr.onload = function () { var r; try { r = JSON.parse(xhr.responseText); } catch (e) {} if (r && r.success) { item.status = 'queued'; item.uploadId = r.result.id; } else { item.status = 'failed'; data.error = errorMessage(r); } }; xhr.onerror = function () { item.status = 'failed'; data.error = 'Upload interrupted. Retry this file.'; }; xhr.onabort = function () { item.status = 'cancelled'; }; xhr.send(form); }); }
        function cancelUpload(item) { if (item.xhr && item.status === 'uploading') item.xhr.abort(); else if (item.uploadId) work(call('media', 'Cancel', { uploadId: item.uploadId }), function () { item.status = 'cancelled'; }); else item.status = 'cancelled'; }
        function saveType() { work(call('sales', 'SaveType', clone(data.ticketForm)), function () { data.notice = 'Ticket type saved.'; load(); }); }
        function refund(o) { var reason = window.prompt('Reason for cancellation or refund:'); if (!reason) return; work(call('sales', 'Refund', { orderId: o.id, reason: reason }), function () { data.notice = 'Admission revoked. Paid refunds are queued for the worker.'; load(); }); }
        function scanCode() { var secret = data.scan.trim(); if (secret.indexOf('admission=') >= 0) secret = new URLSearchParams(secret.split('?')[1] || '').get('admission') || secret; work(call('checkin', 'Scan', { credential: secret }), function (r) { data.scanResult = r; data.scan = ''; }); }
        function camera() { if (!navigator.mediaDevices || !window.BarcodeDetector || !window.isSecureContext) { data.error = 'Camera scanning is unavailable in this browser. Use the admission code field below.'; return; } navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (s) { stream = s; var video = document.querySelector('.de-camera'); video.srcObject = s; video.play(); detector = new BarcodeDetector({ formats: ['qr_code'] }); function tick() { if (!stream || disposed) return; detector.detect(video).then(function (codes) { if (codes.length) { data.scan = codes[0].rawValue; stopCamera(); scanCode(); } else setTimeout(tick, 350); }).catch(function () { data.error = 'Camera could not read this code. Enter it manually.'; stopCamera(); }); } tick(); }).catch(function () { data.error = 'Camera permission was not granted. Enter the admission code manually.'; }); }
        function stopCamera() { if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        function findAttendees() { return call('checkin', 'Attendees', { name: data.search }).then(function (r) { data.attendees = r.attendees; }); }
        function manualCheckin(g) { work(call('checkin', 'Manual', { guestId: g.id, reason: data.overrideReason }), function (r) { data.scanResult = r; }); }
        function issueAdmission(g) { return work(call('checkin', 'IssueAdmission', { guestId: g.id }), function (r) {if(r.revision!=null){data.revision=r.revision;data.event.revision=r.revision;} data.link = r.url; showQr(r.url);if(screen==='guests')return loadGuests(); }); }
        function reverseCheckin(c) { var reason = window.prompt('Reason for reversing this check-in:'); if (reason) work(call('checkin', 'Reverse', { checkinId: c.id, reason: reason }), load); }
        function saveMember() { var input = clone(data.memberForm); input.revision = data.revision; work(call('events', 'Member', input), function () { data.notice = 'Event access updated.'; load(); }); }
        function removeMember(m) { work(call('events','Member',{profileId:m.profileId,remove:true,revision:data.revision}),function(){data.notice='Event access removed.';load();}); }
        function retryJob(j) { work(call('events', 'RetryJob', { jobId: j.id }), function () { data.notice = 'Job queued for retry.'; load(); }); }
        function deleteEvent() { var title = window.prompt('This removes private event records and retains an audit tombstone. Type the event title to confirm:'); if (!title) return; work(call('events', 'DeleteEvent', { revision: data.revision, confirmation: title, keepDriveFiles: true }), function () { navigate('dashboard'); }); }
        function showShare() { data.link = location.origin + location.pathname.replace(/\/admin\/?$/, '/') + '#/app/davvag-events/invitation?eventId=' + encodeURIComponent(eventId); data.notice = (data.form.privacy === 'private'||data.form.admissionType==='invite_only') ? 'For private events, generate a party invitation link from Guests.' : 'Share this published invitation.'; showQr(data.link);openShare('Share invitation',(data.form.privacy === 'private'||data.form.admissionType==='invite_only')?'This shared URL does not grant private access. Use Private link on an invite card for personal access.':'Anyone with this link can view the published invitation.'); }
        function showQr(value) { data.qr = value; setTimeout(function () { var el = document.querySelector('.de-qr'); if (el && window.QRCode) { el.innerHTML = ''; new QRCode(el, { text: value, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M }); el.removeAttribute('title'); } }, 50); }
        function copyLink() { if (navigator.clipboard) navigator.clipboard.writeText(data.link).then(function () { data.notice = 'Link copied.'; }).catch(function () { data.notice = 'Select and copy the link above.'; }); else data.notice = 'Select and copy the link above.'; }
        function loadPublic() {
            if (!eventId) return Promise.reject(new Error('Open an event invitation link.'));
            if (screen === 'tickets' && query.get('admission')) { data.scan = query.get('admission'); return call('sales', 'Admission', { admission: data.scan }).then(function (r) { data.admission = r; showQr(location.href); }); }
            if (screen === 'tickets' && query.get('orderId')) return displayTickets();
            return call('public', 'Invitation').then(function (r) { data.event = r; data.form = r.invitation; data.party = r.party || null; if (data.party) data.uploadForm.uploader = data.party.label; if (data.form.contentType!=='greeting'&&(screen === 'wall' || screen === 'invitation')) pollWall(); if(data.form.attendanceMode==='online')loadJoin(); if (data.form.modules.tickets) return call('sales', 'Types').then(function (r) { data.ticketTypes = r.types; }); });
        }
        function exchange(secret) { return call('public', 'Exchange', { credential: secret }).then(function () { query.delete('credential'); history.replaceState(null, '', location.pathname + location.search + location.hash.split('?')[0] + '?' + query.toString()); }); }
        function unlock() { work(call('public', 'Unlock', { gateCode: data.form.gateCode }), function () { load(); }); }
        function respond() { work(call('public', 'Respond', { attendees: data.party.attendees, operation: data.operation }), function (r) { data.party = r; data.operation = randomKey();if(data.form.attendanceMode==='online')loadJoin(); data.notice = 'Thank you. Your response has been saved.'; }); }
        function addPlusOne() { if (data.party.attendees.length < data.party.maxAttendees) data.party.attendees.push({ id: '', name: '', rsvp: 'Attending', dietary: '', accessibility: '', accessible: false }); }
        function lookupSeat() { work(call('public', 'Seat', { name: data.search }), function (r) { data.assignments = r.seats; data.notice = r.seats.length ? 'Your seat is ready below.' : 'Your host has not assigned a seat yet.'; }); }
        function calendar() { work(call('public', 'Calendar'), function (r) { download(r.filename, r.content, 'text/calendar'); }); }
        function hasSection(name) { if(data.form.contentType==='greeting'&&name!=='message')return false;if(data.form.attendanceMode==='online'&&name==='seating')return false;return data.form.design && data.form.design.sections.indexOf(name) >= 0; }
        function pollWall() { clearTimeout(timer); if (disposed || document.hidden || !data.event || !data.form.modules || !data.form.modules.greetings) return; call('greetings', 'Wall', { offset: data.wallOffset }).then(function (r) { data.greetings = r.greetings; data.wallNext = r.nextOffset; data.wallState = ''; timer = setTimeout(pollWall, r.pollSeconds * 1000); }).catch(function () { data.wallState = 'Reconnecting to the memory wall…'; timer = setTimeout(pollWall, 10000); }); }
        function wallPage(offset) { data.wallOffset = offset; pollWall(); }
        function submitGreeting() { var input = clone(data.greetingForm); input.operation = data.operation; work(call('greetings', 'Submit', input), function (r) { data.greetingForm.message = ''; data.operation = randomKey(); data.notice = r.status === 'pending' ? 'Your message is waiting for host approval.' : 'Your message is on the memory wall.'; pollWall(); }); }
        function checkout() { var input = clone(data.checkoutForm); input.attendees = input.names.split('\n').map(function (n) { return n.trim(); }).filter(Boolean); input.operation = data.operation; work(call('sales', 'Checkout', input), function (r) { if (r.retrieval) sessionStorage.setItem('davvag-order-' + r.id, r.retrieval); if (r.checkoutUrl) location.assign(r.checkoutUrl); else { query.set('orderId', r.id); navigate('tickets', eventId); location.hash = '#/app/davvag-events/tickets?eventId=' + eventId + '&orderId=' + r.id; } }); }
        function displayTickets() { var id = query.get('orderId'); return call('sales', 'DisplayTickets', { orderId: id, retrieval: sessionStorage.getItem('davvag-order-' + id) }).then(function (r) { data.order = r; if (r.tickets.length) showQr(r.tickets[0].url); }); }
        function money(minor, currency) { try { return new Intl.NumberFormat(undefined, { style: 'currency', currency: currency }).format(minor / Math.pow(10, new Intl.NumberFormat(undefined, { style: 'currency', currency: currency }).resolvedOptions().maximumFractionDigits)); } catch (e) { return minor + ' minor units ' + currency; } }
        function date(value, timezone) { if (!value) return ''; try { return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone || data.form.timezone || 'UTC' }).format(new Date(value)); } catch (e) { return value; } }
    };
})();
