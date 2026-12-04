(function () {
    'use strict';
    function localDate(value, timezone) {
        if (!value) return '';
        try { var parts = new Intl.DateTimeFormat('en-CA', {timeZone: timezone || 'UTC',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(value));var p={};parts.forEach(function(x){p[x.type]=x.value;});return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute; } catch(e) { return ''; }
    }
    function readableLocal(value) { if(!value)return '';try{return new Intl.DateTimeFormat(undefined,{timeZone:'UTC',year:'numeric',month:'long',day:'numeric',hour:'numeric',minute:'2-digit'}).format(new Date(value+'Z'));}catch(e){return value.replace('T',' ');} }
    function escapeCard(value) { return String(value == null ? '' : value).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
    var cardIcons={sparkle:'✦',heart:'♥',flower:'❀',star:'★',gift:'🎁',music:'♫'};
    function cardImage(value,kind) {
        if(!/^data:image\/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+$/.test(value||'')||value.length>100000)return '';
        return '<img class="card-'+kind+'" src="'+value+'" alt="'+(kind==='cover'?'Invitation image':'Decorative icon')+'">';
    }
    function cardDocument(template, fields, design, live) {
        if(!template||!template.html)return '';
        design=design||{};
        var html=String(template.html),css=String(template.css||'');
        if(/<\s*(script|iframe|object|embed|link|meta|base|form|input|button|a|svg|math|style|html|head|body|img)\b/i.test(html)||/\son[a-z]+\s*=/i.test(html)||/[<\\]|\/\*|@import\b|url\s*\(|expression\s*\(/i.test(css))return '<!doctype html><p>This design needs valid card HTML and self-contained CSS before it can be previewed.</p>';
        var backgroundImage=cardImage(design.backgroundImage,'background');
        var cover=cardImage(design.cover,'cover'),icon=cardImage(design.iconImage,'icon')||escapeCard(cardIcons[design.icon]||'✦');
        if(html.indexOf('{{cover}}')<0&&cover)html=cover+html;if(html.indexOf('{{icon}}')<0){if(/class="ornament"/.test(html))html=html.replace(/(<div class="ornament">)[\s\S]*?(<\/div>)/,'$1{{icon}}$2');else html='<div class="ornament" style="text-align:center;padding:16px;color:var(--accent)">{{icon}}</div>'+html;}
        html=html.replace(/\{\{\s*([A-Za-z]+)\s*\}\}/g,function(_,key){return key==='cover'?cover:key==='icon'?icon:escapeCard(fields[key]||'');});
        var activities={media:['Share the day','Photo and video sharing'],greeting:['Leave a little love','Guest greetings and memories'],participation:['Save your place','Participation / RSVP']};
        html=html.replace(/\[(media|greeting|participation)\]/g,function(_,key){return live?'':'<section class="card-activity"><strong>'+activities[key][0]+'</strong><p>'+activities[key][1]+' · live on your invitation</p></section>';});
        var accent=/^#[a-f0-9]{6}$/i.test(design.accent)?design.accent:'#264b42',background=/^#[a-f0-9]{6}$/i.test(design.background)?design.background:'#f4f9f6';
        var font=design.font==='sans'?'Arial,sans-serif':design.font==='rounded'?'Trebuchet MS,sans-serif':'Georgia,serif';
        var motion=['float','fade','pulse','none'].indexOf(design.animation)>=0?design.animation:'float',layout=['classic','poster','frame'].indexOf(design.layout)>=0?design.layout:'classic';
        var extras='.card-cover{display:block;width:100%;max-height:260px;object-fit:cover;border-radius:18px;margin:0 auto 24px}.card-icon{width:64px;height:64px;object-fit:contain;vertical-align:middle}.card-activity{margin:16px;padding:22px;border:1px solid currentColor;border-radius:16px;color:var(--accent);font-family:var(--font)}.card-activity p{font:14px/1.6 Arial,sans-serif}.layout-frame .content{border:1px solid currentColor;padding:32px;max-width:100%}.layout-poster .content{text-align:left}.layout-poster h1{font-family:Arial,sans-serif;font-weight:800;font-size:52px}.motion-none *{animation:none!important}.motion-fade .halo{animation:none}.motion-fade .content{animation:cardFade 1.2s ease both}.motion-pulse .ornament{animation:cardPulse 3s ease-in-out infinite}.motion-pulse .halo{animation:none}@keyframes cardFade{from{opacity:0}to{opacity:1}}@keyframes cardPulse{50%{transform:scale(1.12)}}';
        if(backgroundImage){
            extras+='.card-page{position:relative;isolation:isolate;min-height:100vh}.card-background-layer{position:absolute;inset:0;overflow:hidden;z-index:-1;pointer-events:none}.card-background{display:block;width:100%;height:100%;object-fit:cover}.card-background-layer::after{content:"";position:absolute;inset:0;background:var(--background);opacity:.55}.card-page .card{background:transparent}.card-page .card-activity{background:transparent}';
            html='<div class="card-page"><div class="card-background-layer" aria-hidden="true">'+backgroundImage+'</div>'+html+'</div>';
        }
        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; script-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;; img-src data:; connect-src &#39;none&#39;; font-src &#39;none&#39;; form-action &#39;none&#39;; base-uri &#39;none&#39;"><style>:root{--accent:'+accent+';--background:'+background+';--font:'+font+'}html,body{margin:0;background:var(--background);color:var(--accent);font-family:var(--font)}'+css+extras+'\n@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}}</style></head><body class="motion-'+motion+' layout-'+layout+'">'+html+'</body></html>';
    }
    window.DavvagEventCards={localDate:localDate,readableLocal:readableLocal,document:cardDocument};
    window.DavvagEventsUI = function (exports, screen) {
        var router, vm, timer, stream, detector, disposed = false, modalReturnFocus, planReturnFocus, templateReturnFocus;
        var publicScreen = ['invitation', 'wall', 'upload', 'tickets'].indexOf(screen) >= 0;
        var query = new URLSearchParams((location.hash.split('?')[1] || ''));
        var eventId = query.get('eventId') || '';
        var data = {
            editorStep: 'details', pickerDates: {start:'',end:'',rsvpDeadline:''}, timezones: [], templateForm: {id:null,version:0,name:'',thumbnail:'',occasion:'all',html:'',css:'',active:true,design:{accent:'#264b42',background:'#f4f9f6',font:'serif'}}, templateBuilderOpen:false, templateSearch:'', templateFilter:'all', previewWidth:'phone', pendingTemplate:null, wallet:{available:false,balance:null,owned:[]}, walletLoaded:false, designerCodes:['participation','greeting','media'], imageBusy:false,
            screen: screen, eventId: eventId, publicScreen: publicScreen, loading: true, busy: false, error: '', notice: '', session: null,
            usedTemplates: [], events: [], nextOffset: null, event: null, form: {}, templates: [], partyForm: { names: '', email: '', whatsapp: '', group: '', vip: false, plusOnes: 0, emailConsent: false },
            occasions: [], adminSettings: null, customOccasions: [], newOccasion: '',
            party: null, selectedParty: '', csv: '', duplicatePolicy: 'reject', importPreview: null, link: '', qr: '',
            tables: [], assignments: [], guests: [], layoutRevision: 0, revision: 0, zoom: 1, planExpanded: false, dragPlanBox: '',
            sections: [], groupRules: [], activeSection: '', selectedTableId: '', nextTableNumber: 1, seatingView: 'map', seatingModal: '', confirmSeatingDelete: false, groupGuestSearch: '',
            tableForm: { tableId:null,number:1,count:1,label:'',shape:'round',capacity:8,sectionId:'',x:240,y:240,rotation:0,vip:false,accessibleText:'',releaseOccupied:false,seatStart:1,seatPrefix:'',operation:'' },
            rowForm: {rows:4,seatsPerRow:10,firstRow:'A',startNumber:1,numbering:'perRow',sectionId:'',accessible:false,operation:''},
            sectionForm: {id:null,label:'',color:'#54866a',moveToUnsectioned:false},
            groupForm: {id:null,originalLabel:'',label:'',color:'#53765e',sectionId:'',keepTogether:true,guestIds:[]},
            assignForm: { guestId: '', seatId: '', locked: false, unlock: false }, autoPlan: null, allowSplit: false, guestFilter: '', groupFilter: '', vipOnly: false,
            greetings: [], greetingForm: { displayName: '', message: '', anonymous: false }, wallOffset: 0, wallNext: null, wallState: '', presentation: false,
            media: [], drive: null, files: [], uploadForm: { uploader: '', consent: false },
            ticketTypes: [], orders: [], ticketForm: { name: '', price: 0, currency: '', capacity: 100, limit: 6, start: '', end: '' },
            checkoutForm: { typeId: '', names: '', email: '', emailConsent: false }, order: null, admission: null, scan: '', scanResult: null, attendees: [], search: '', overrideReason: '',
            report: null, memberForm: { profileId: '', role: 'manager', grants: ['edit', 'guests', 'seating', 'moderate', 'reports'] }, setupText: '', operation: randomKey(),
            tabs: ['dashboard', 'editor', 'template-designer', 'guests', 'seating', 'greetings', 'media', 'ticketing', 'checkin', 'reports', 'settings']
        };
        exports.vue = {
            data: data,
            computed: {
                canAdmin: function(){return !!(data.session&&data.session.actor&&data.session.actor.admin);},
                filteredTemplates: function(){return personalTemplates().filter(function(t){return (!data.templateSearch||(t.name||'').toLowerCase().indexOf(data.templateSearch.toLowerCase())>=0)&&(data.templateFilter==='all'||(data.templateFilter==='free'?!(t.priceCredits>0):t.priceCredits>0));});},
                canManageTemplates: function(){return !!(data.session&&data.session.actor);},
                canPublishTemplate: function(){return !!(data.session&&data.session.actor&&!data.templateForm.privateOnly&&!data.templateForm.sourceTemplateId);},
                hasEventWorkspace: function(){return !publicScreen&&!!data.event&&data.event.role==='owner';},
                matchingTemplates: function () { return data.templates.filter(function(t){return t.active!==false&&(!t.custom||t.occasion==='all'||t.occasion===data.form.occasion);}); },
                selectedTemplate: function () { return selectedTemplate(); },
                cardDocument: function () { return cardDocument(selectedTemplate(),cardFields(),data.form.design||{},publicScreen); },
                purchasePreviewDocument: function(){return data.pendingTemplate?(screen==='editor'?cardDocument(data.pendingTemplate,cardFields(),data.pendingTemplate.design):templateThumbnail(data.pendingTemplate)):'';},
                adminCardDocument: function () { return cardDocument(data.templateForm,{title:'An evening to remember',hosts:'Your hosts',heading:data.templateForm.heading||'You are invited',venue:'The Garden House',address:'24 Orchard Lane',start:'Saturday, 12 June at 5:00 PM',end:'Saturday, 12 June at 9:00 PM',message:data.templateForm.message||'We would love to celebrate with you.',timezone:'Event time',rsvpDeadline:'1 June'},data.templateForm.design||{}); },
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
                    var font = d.font === 'serif' ? 'Georgia, serif' : d.font === 'rounded' ? 'Trebuchet MS, sans-serif' : 'Arial, sans-serif';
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
                title: function () { return screen === 'admin-settings' ? 'Admin settings' : screen === 'template-designer' ? 'Make every invitation feel personal.' : screen === 'seating' ? 'Arrange a place for everyone.' : screen === 'dashboard' ? 'Make room for a great occasion.' : screen === 'editor' ? (data.editorStep === 'details' ? 'Tell us about your event.' : data.editorStep === 'design' ? 'Choose your invitation.' : 'Ready to invite everyone?') : screen.charAt(0).toUpperCase() + screen.slice(1); }
            },
            methods: {
                saveGoogleSettings: function(){return saveAdminSettings('google');}, saveOccasions: function(){if(data.newOccasion.trim()&&!addOccasion())return Promise.resolve();return saveAdminSettings('occasions');}, addOccasion: addOccasion, occasionName: occasionName,
                previewTemplate:previewTemplate, closeTemplatePreview:closeTemplatePreview, applyPreviewTemplate:applyPreviewTemplate, previewKeys:previewKeys, templateImage:templateImage, inspectTemplate:openTemplateEditor, newVisualTemplate:newVisualTemplate, buildVisualTemplate:buildVisualTemplate, updateDesignerCodes:updateDesignerCodes, uploadCardImage:uploadCardImage, clearCardImage:clearCardImage, templatePrice:templatePrice, isTemplateLocked:isTemplateLocked, unlockTemplate:unlockTemplate, useDesignerTemplate:useDesignerTemplate, scrollToActivity:scrollToActivity,
                navigate: navigate, refresh: refresh, create: create, saveEvent: saveEvent, transition: transition, chooseTemplate: chooseTemplate, continueToDesign: continueToDesign, reviewInvitation: reviewInvitation, changeTimezone: changeTimezone, templateThumbnail: templateThumbnail, openTemplateEditor: openTemplateEditor, saveTemplate: saveTemplate,
                addAgenda: function () { data.form.agenda.push({ id: randomKey(), title: '', time: '', description: '' }); },
                removeAgenda: function (i) { data.form.agenda.splice(i, 1); }, moveSection: moveSection,
                toggleSection: function(name) { var a=data.form.design.sections, i=a.indexOf(name); if(i<0)a.push(name);else a.splice(i,1); },
                addParty: addParty, selectParty: selectParty, respondParty: respondParty, rotateLink: rotateLink, revokeLink: revokeLink, sendInvite: sendInvite,
                previewImport: previewImport, applyImport: applyImport, exportCsv: exportCsv, readCsv: readCsv,
                openTable: openTable, openRows: openRows, openSection: openSection, openGroup: openGroup, closeSeatingModal: closeSeatingModal, saveRows: saveRows, saveSection: saveSection, saveGroup: saveGroup, deleteSection: deleteSection, deleteGroup: deleteGroup, selectSection: selectSection, selectTable: selectTable, openAssignment: openAssignment, releaseSeat: releaseSeat, seatPoint: seatPoint, seatAssignment: seatAssignment, seatColour: seatColour, tableTitle: tableTitle, sectionName: sectionName, selectedCount: selectedCount, groupMemberCount: groupMemberCount, selectVisibleGroupMembers: selectVisibleGroupMembers, shapeName: shapeName, rowWidth: rowWidth, saveTable: saveTable, editTable: editTable, deleteTable: deleteTable, assign: assign, previewAuto: previewAuto, applyAuto: applyAuto,
                fitPlan: fitPlan, centerPlan: centerPlan, togglePlanExpanded: togglePlanExpanded, seatName: seatName, tableDrag: tableDrag, dragGuest: dragGuest, dropGuest: dropGuest, printPlan: function () { data.seatingView='list';setTimeout(function(){window.print();},50); },
                moderate: moderate, submitGreeting: submitGreeting, wallPage: wallPage, togglePresentation: function () { data.presentation = !data.presentation; },
                connectDrive: connectDrive, disconnectDrive: disconnectDrive, chooseFiles: chooseFiles, uploadFiles: uploadFiles, cancelUpload: cancelUpload,
                saveType: saveType, checkout: checkout, displayTickets: displayTickets, refund: refund, scanCode: scanCode, camera: camera, stopCamera: stopCamera,
                findAttendees: findAttendees, manualCheckin: manualCheckin, issueAdmission: issueAdmission, reverseCheckin: reverseCheckin,
                saveMember: saveMember, removeMember: removeMember, retryJob: retryJob, deleteEvent: deleteEvent, preview: preview, showShare: showShare,
                exchange: exchange, unlock: unlock, respond: respond, addPlusOne: addPlusOne, lookupSeat: lookupSeat, calendar: calendar,
                showQr: showQr, copyLink: copyLink, money: money, date: date, hasSection: hasSection,
                statusClass: function (s) { return 'de-pill de-status-' + String(s || '').toLowerCase(); },
                disabledTab: function (tab) { if (!data.event) return false; var role = data.event.role; return role === 'checkin' ? ['dashboard', 'checkin'].indexOf(tab) < 0 : role === 'moderator' ? ['dashboard', 'greetings'].indexOf(tab) < 0 : false; }
            },
            onReady: function (app) { vm = app; router = exports.getShellComponent('soss-routes'); bootstrap(); },
            beforeDestroy: function () { disposed = true; clearTimeout(timer); stopCamera(); document.removeEventListener('visibilitychange', visibility);document.removeEventListener('keydown',modalKeys);document.removeEventListener('keydown',planKeys); }
        };
        exports.onReady = function () {
        var id = "davvag-events-common-css", href = "components/davvag-events/event-style/file/events.css?v=1.5.0";
        var link = document.getElementById(id);
        if (!link) {
            link = document.createElement("link"); link.id = id; link.rel = "stylesheet";
            link.href = href; document.head.appendChild(link);
        } else if (link.getAttribute("href") !== href) { link.href = href; }
    };
        function randomKey() { var bytes = new Uint8Array(16); crypto.getRandomValues(bytes); return Array.prototype.map.call(bytes, function (b) { return ('0' + b.toString(16)).slice(-2); }).join(''); }
        function clone(v) { return JSON.parse(JSON.stringify(v)); }
        function errorMessage(e) { var r = e && (e.responseJSON || e); if (r && r.result && r.result.message) return r.result.message; if (r && r.message) return r.message; return 'The request failed. Check your connection and retry.'; }
        function call(service, method, input) {
            var api = exports.getComponent(service); input = input || {}; if (eventId && !input.eventId) input.eventId = eventId; if (data.session) input.csrf = data.session.csrf;
            return new Promise(function (resolve, reject) { if (!api || !api.services || !api.services[method]) { reject(new Error('The event service did not load. Refresh this page.')); return; } api.services[method](input).then(function (r) { if (r.success) resolve(r.result); else reject(r); }).error(reject); });
        }
        function work(promise, done) { data.busy = true; data.error = ''; data.notice = ''; return promise.then(function (r) { if (done) done(r); return r; }).catch(function (e) { data.error = errorMessage(e); }).then(function (r) { data.busy = false; return r; }); }
        function refresh() { return !publicScreen && (!data.session || !data.session.actor) ? bootstrap() : load(); }
        function bootstrap() {
            data.loading = true; data.error = '';
            return call('events', 'Session').then(function (s) { data.session = s; data.templates = s.templates; data.occasions=s.occasions||[{id:'wedding',label:'Wedding',active:true},{id:'birthday',label:'Birthday',active:true},{id:'business',label:'Business party',active:true},{id:'corporate',label:'Corporate gathering',active:true},{id:'ticketed',label:'Ticketed event',active:true}]; if (!publicScreen && !s.actor) { data.error = s.identityError ? s.identityError.message : 'Sign in to DAVVAG to manage events.'; data.loading = false; return; }
                if(!publicScreen&&['editor','template-designer'].indexOf(screen)>=0)loadWallet(); if (query.get('credential')) return exchange(query.get('credential')).then(load); return load();
            }).catch(function (e) { data.error = errorMessage(e); data.loading = false; });
            document.addEventListener('visibilitychange', visibility);
        }
        function visibility() { clearTimeout(timer); if (!document.hidden && (screen === 'wall' || screen === 'invitation')) pollWall(); }
        function navigate(tab, id) { var targetId = typeof id === 'string' ? id : eventId; var tail = tab + (targetId ? '?eventId=' + encodeURIComponent(targetId) : ''); if (router && router.appNavigate) router.appNavigate('../' + tail); else location.hash = '#/app/davvag-events/' + tail; }
        function load() {
            data.loading = true; data.error = '';
            var promise;
            if (publicScreen) promise = loadPublic();
            else if(screen === 'admin-settings'){data.event=null;data.adminSettings=null;if(!data.session.actor.admin)promise=Promise.reject(new Error('Only system administrators can change Events admin settings.'));else promise=call('events','AdminSettings').then(applyAdminSettings);}
            else if (screen === 'dashboard' && !eventId) { data.event=null; promise = listEvents(0); }
            else if(screen === 'template-designer'&&!eventId){data.event=null;data.templateBuilderOpen=false;data.loading=false;return Promise.resolve();}
            else if (!eventId && screen === 'editor') { initializeEventForm(data.templates[0]);applyRequestedTemplate(); data.loading = false; return Promise.resolve(); }
            else if (!eventId) { promise = listEvents(0); data.notice = 'Choose an event to continue.'; }
            else { data.event=null;data.form={};promise = call('events', 'Event').then(function (e) { data.event = e; data.revision = e.revision; data.form = clone(e.draft || {});if(data.form.design)data.form.design=normalDesign(data.form.design); if(screen === 'editor'){hydrateDates();applyRequestedTemplate();} data.orders = e.orders || []; if(screen==='template-designer'){data.templateBuilderOpen=false;return;} if (screen === 'editor') return; if (screen === 'guests') return loadGuests(); if (screen === 'seating') return loadPlan(); if (screen === 'greetings') return loadModeration(); if (screen === 'media') return loadMedia(); if (screen === 'ticketing') { data.ticketTypes = e.ticketTypes || []; data.ticketForm.start = new Date().toISOString().replace(/\.\d+Z$/, 'Z'); data.ticketForm.end = e.draft.end; } if (screen === 'checkin') return findAttendees(); if (screen === 'reports') return call('events', 'Report').then(function (r) { data.report = r; }); }); }
            return Promise.resolve(promise).catch(function (e) { data.error = errorMessage(e); }).then(function () { data.loading = false; });
        }
        function listEvents(offset) { return call('events', 'ListEvents', { offset: offset }).then(function (r) { data.events = offset ? data.events.concat(r.events) : r.events; data.nextOffset = r.nextOffset; if (r.nextOffset !== null) return listEvents(r.nextOffset); }); }
        function create() { navigate('editor', ''); }
        function occasionName(id){var occasion=data.occasions.filter(function(o){return o.id===id;})[0];return occasion?occasion.label:id;}
        function applyAdminSettings(settings){data.adminSettings=settings;data.customOccasions=clone(settings.occasions.filter(function(o){return !o.builtin;}));data.occasions=clone(settings.occasions);}
        function addOccasion(){var label=data.newOccasion.trim();if(!label){data.error='Enter an occasion name.';return;}if(data.occasions.concat(data.customOccasions).some(function(o){return o.label.toLowerCase()===label.toLowerCase();})){data.error='An occasion with this name already exists.';return;}data.customOccasions.push({id:'',label:label,active:true,builtin:false});data.newOccasion='';data.error='';return true;}
        function saveAdminSettings(section){
            if(!data.adminSettings||!data.session.actor.admin)return Promise.resolve();
            var input={section:section,revision:data.adminSettings.revision};
            if(section==='google')input.google=clone(data.adminSettings.google);else input.occasions=clone(data.customOccasions);
            return work(call('events','SaveAdminSettings',input),function(settings){
                // Keep unsaved edits in the other panel while updating the shared revision.
                var google=clone(data.adminSettings.google),occasions=clone(data.customOccasions);
                applyAdminSettings(settings);if(section==='google')data.customOccasions=occasions;else data.adminSettings.google=google;
                data.notice=section==='google'?'Google Drive settings saved. Event owners can connect from Media.':'Custom occasions saved and available for new events and templates.';
            });
        }
        function initializeEventForm(t) { var now = new Date(Date.now() + 7 * 86400000); var end = new Date(now.getTime() + 4 * 3600000); data.form = { title: '', occasion: t.occasion, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC', start: now.toISOString().replace(/\.\d+Z$/, 'Z'), end: end.toISOString().replace(/\.\d+Z$/, 'Z'), rsvpDeadline: '', venue: '', address: '', maps: '', hosts: '', heading: t.heading, message: t.message, capacity: 100, privacy: 'private', moderation: true, nameLookup: false, gateCode: '', design: normalDesign(t.design), agenda: [], modules: { rsvp: true, seating: true, greetings: true, media: false, tickets: t.occasion === 'ticketed' }, windows: { rsvp: true, checkin: true, greetings: true, media: false, sales: true }, wallSeconds: 10, mediaMaxFiles: 10, mediaMaxBytes: 52428800 }; data.form.templateId=t.id||t.occasion+'-v1';data.form.templateVersion=t.version||1;data.form.templateSnapshot=t.html?clone(t):null;hydrateDates(); }
        function selectedTemplate() { var f=data.form;if(publicScreen&&!f.templateSnapshot)return null;if(f.templateSnapshot)return Object.assign({occasion:f.occasion,design:f.design},f.templateSnapshot);return data.templates.filter(function(t){return t.id===f.templateId&&t.version===(f.templateVersion||1);})[0] || data.templates.filter(function(t){return t.occasion===f.occasion;})[0] || null; }
        function hydrateDates() { data.pickerDates={start:localDate(data.form.start,data.form.timezone),end:localDate(data.form.end,data.form.timezone),rsvpDeadline:localDate(data.form.rsvpDeadline,data.form.timezone)};try{data.timezones=data.session&&data.session.timezones?data.session.timezones:(Intl.supportedValuesOf?Intl.supportedValuesOf('timeZone'):['UTC','Asia/Colombo','Asia/Kolkata','Asia/Dubai','Europe/London','Europe/Paris','America/New_York','America/Los_Angeles','Australia/Sydney']);}catch(e){data.timezones=['UTC'];}if(data.timezones.indexOf(data.form.timezone)<0)data.timezones.unshift(data.form.timezone);if(data.timezones.indexOf('UTC')<0)data.timezones.unshift('UTC'); }
        function changeTimezone() { data.notice='The dates and times you enter will use '+data.form.timezone.replace(/_/g,' ')+'.'; }
        function continueToDesign() { data.error='';if(!data.form.title||!data.form.venue||!data.pickerDates.start||!data.pickerDates.end){data.error='Add an event name, venue, start time and end time to continue.';return;}if(data.pickerDates.end<=data.pickerDates.start){data.error='Choose an end time after the start time.';return;}if(!data.event)data.form.modules.tickets=data.form.occasion==='ticketed';data.editorStep='design';var selected=selectedTemplate();if(!selected||(selected.occasion!==data.form.occasion&&selected.occasion!=='all')){var options=data.templates.filter(function(t){return t.active!==false&&(t.occasion===data.form.occasion||t.occasion==='all');});if(options.length)chooseTemplate(options[0]);} }
        function reviewInvitation() {var before=data.editorStep;continueToDesign();if(data.error){data.editorStep=before;return;}return saveEvent();}
        function chooseTemplate(t) { if(isTemplateLocked(t)){previewTemplate(t);return;} if(!data.form.design){initializeEventForm(t);return;}var previous=selectedTemplate();var useWording=t.occasion===data.form.occasion||t.occasion==='all';if(useWording&&(!data.form.heading||(previous&&data.form.heading===previous.heading)))data.form.heading=t.heading;if(useWording&&(!data.form.message||(previous&&data.form.message===previous.message)))data.form.message=t.message;data.form.templateId=t.id;data.form.templateVersion=t.version;data.form.templateSnapshot=clone(t);data.form.design=normalDesign(t.design); }
        function cardFields() {var f=data.form;return {title:f.title||'Your event name',hosts:f.hosts,heading:f.heading,message:f.message,venue:f.venue||'Your chosen venue',address:f.address,start:screen==='editor'?readableLocal(data.pickerDates.start):date(f.start),end:screen==='editor'?readableLocal(data.pickerDates.end):date(f.end),rsvpDeadline:screen==='editor'?readableLocal(data.pickerDates.rsvpDeadline):date(f.rsvpDeadline),timezone:f.timezone};}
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
        function normalDesign(d) {return Object.assign({accent:'#264b42',background:'#f4f9f6',font:'serif',cover:'',backgroundImage:'',iconImage:'',icon:'sparkle',animation:'float',layout:'classic',sections:['message','details','agenda','rsvp','seating','greetings','media','tickets']},clone(d||{}));}
        function ownsTemplate(t) {return !!(data.session&&data.session.actor&&t&&((t.createdBy&&String(t.createdBy)===String(data.session.actor.id))||t.ownedByMe));}
        function canEditTemplate(t) {return ownsTemplate(t)||!!(t&&t.inLibrary)||!!(t&&data.wallet.owned.indexOf(t.id)>=0);}
        function personalTemplates() {
            var library={};data.usedTemplates.forEach(function(t){if(!library[t.id]||library[t.id].version<t.version)library[t.id]=t;});
            data.templates.forEach(function(t){if(ownsTemplate(t)||data.wallet.owned.indexOf(t.id)>=0)library[t.id]=t;});
            return Object.keys(library).map(function(id){return library[id];});
        }
        function openTemplateEditor(t) {
            if(t&&!canEditTemplate(t)){data.error='Edit a template you created, used on your events, or purchased.';return;}
            var base=t||data.templates.filter(function(item){return !item.custom;})[0];if(!base)return;
            var own=ownsTemplate(t),copy=!!t&&!own;
            data.templateForm={id:own&&t.custom?t.id:null,version:own&&t.custom?t.version:0,name:t?t.name+(copy?' (private copy)':''):'My celebration card',thumbnail:base.thumbnail||'',occasion:t?t.occasion:'all',html:base.html||'',css:base.css||'',heading:base.heading||'You are invited',message:base.message||'',priceCredits:own?base.priceCredits||0:0,visibility:own?base.visibility||'private':'private',privateOnly:copy||!!base.privateOnly,active:t?t.active!==false:true,design:normalDesign(base.design)};
            if(copy){data.templateForm.sourceTemplateId=base.id;data.templateForm.sourceTemplateVersion=base.version;}
            else if(own&&base.sourceTemplateId){data.templateForm.sourceTemplateId=base.sourceTemplateId;data.templateForm.sourceTemplateVersion=base.sourceTemplateVersion;}
            data.designerCodes=['participation','greeting','media'].filter(function(key){return data.templateForm.html.indexOf('['+key+']')>=0;});data.templateBuilderOpen=true;
        }
        function newVisualTemplate() {openTemplateEditor(null);data.templateForm.privateOnly=false;data.templateForm.visibility='private';data.designerCodes=['participation','greeting','media'];buildVisualTemplate();}
        function buildVisualTemplate() {
            var base=data.templates.filter(function(t){return !t.custom;})[0];if(!base)return;
            data.templateForm.html=base.html.replace(/\[(media|greeting|participation)\]/g,'')+data.designerCodes.map(function(key){return '['+key+']';}).join('');data.templateForm.css=base.css;
        }
        function updateDesignerCodes(){data.templateForm.html=data.templateForm.html.replace(/\[(media|greeting|participation)\]/g,'')+data.designerCodes.map(function(key){return '['+key+']';}).join('');var map={participation:'rsvp',greeting:'greetings',media:'media'};data.templateForm.design.sections=data.templateForm.design.sections.filter(function(name){return ['rsvp','greetings','media'].indexOf(name)<0;}).concat(data.designerCodes.map(function(key){return map[key];}));}
        function saveTemplate() {if(data.imageBusy||data.busy)return;var payload=clone(data.templateForm);if(payload.privateOnly||payload.sourceTemplateId){payload.visibility='private';payload.priceCredits=0;}return work(call('events','SaveTemplate',payload),function(t){data.templates=data.templates.filter(function(old){return old.id!==t.id;});data.templates.push(t);data.templateForm=clone(t);data.notice=t.visibility==='market'?'Your original template is published in the market.':'Template saved privately to your library.';});}
        function templatePrice(t){return t.priceCredits>0?(data.wallet.owned.indexOf(t.id)>=0?'Unlocked':t.priceCredits+' credits'):'Free';}
        function isTemplateLocked(t){return t.priceCredits>0&&!ownsTemplate(t)&&data.wallet.owned.indexOf(t.id)<0;}
        function loadWallet(){return call('events','TemplateWallet').then(function(w){data.wallet=w;data.usedTemplates=w.usedTemplates||[];data.walletLoaded=true;}).catch(function(){data.wallet={available:false,balance:null,owned:[]};data.walletLoaded=true;});}
        function unlockTemplate(){var t=data.pendingTemplate;if(!t||data.busy)return;return work(call('events','UnlockTemplate',{templateId:t.id,templateVersion:t.version,priceCredits:t.priceCredits}),function(){if(data.wallet.owned.indexOf(t.id)<0)data.wallet.owned.push(t.id);closeTemplatePreview(true);if(screen==='editor')chooseTemplate(t);data.notice='Design unlocked. You can reuse it on your events.';loadWallet();});}
        function useDesignerTemplate(){var t=data.templates.filter(function(t){return t.id===data.templateForm.id;})[0];if(!t)t=data.templates.filter(function(t){return t.name===data.templateForm.name&&!t.custom;})[0];if(!t){data.error='Save this reusable template before using it on an event.';return;}if(isTemplateLocked(t)){previewTemplate(t);return;}try{sessionStorage.setItem('davvag-events-card-choice',JSON.stringify({id:t.id,design:data.templateForm.design,heading:data.templateForm.heading,message:data.templateForm.message,at:Date.now()}));}catch(e){}location.hash='#/app/davvag-events/editor?'+(eventId?'eventId='+encodeURIComponent(eventId)+'&':'')+'templateId='+encodeURIComponent(t.id);}
        function applyRequestedTemplate(){var id=query.get('templateId');if(!id)return;var t=data.templates.filter(function(t){return t.id===id;})[0];if(t){if(!eventId&&t.occasion!=='all')data.form.occasion=t.occasion;chooseTemplate(t);try{var choice=JSON.parse(sessionStorage.getItem('davvag-events-card-choice')||'null');sessionStorage.removeItem('davvag-events-card-choice');if(choice&&choice.id===id&&Date.now()-choice.at<900000&&!isTemplateLocked(t)){data.form.design=normalDesign(choice.design);data.form.heading=choice.heading;data.form.message=choice.message;}}catch(e){}if(eventId)data.editorStep='design';}query.delete('templateId');}
        function setCardImage(target,key,value){if(target==='template'&&key==='thumbnail')data.templateForm.thumbnail=value;else (target==='template'?data.templateForm.design:data.form.design)[key]=value;}
        function clearCardImage(target,key){setCardImage(target,key,'');}
        function uploadCardImage(event,target,key){
            var file=event.target.files&&event.target.files[0];if(!file)return;event.target.value='';
            if(['image/jpeg','image/png','image/webp'].indexOf(file.type)<0||file.size>10000000){data.error='Choose a JPEG, PNG or WebP image under 10 MB.';return;}
            data.imageBusy=true;data.error='';var reader=new FileReader();
            reader.onerror=function(){data.imageBusy=false;data.error='The image could not be read. Choose another file.';};
            reader.onload=function(){var image=new Image();image.onerror=reader.onerror;image.onload=function(){
                try{var canvas=document.createElement('canvas'),scale=Math.min(1,900/image.width,900/image.height);canvas.width=Math.max(1,Math.round(image.width*scale));canvas.height=Math.max(1,Math.round(image.height*scale));canvas.getContext('2d').drawImage(image,0,0,canvas.width,canvas.height);var value=canvas.toDataURL('image/webp',0.8),quality=0.7;
                    while(value.length>100000&&quality>=0.2){value=canvas.toDataURL('image/webp',quality);quality-=0.1;}
                    if(value.length>100000)throw Error('This image has too much detail. Choose a smaller image.');
                    setCardImage(target,key,value);data.notice='Image added. Your preview is up to date.';
                }catch(e){data.error=e.message||'Choose a smaller image.';}data.imageBusy=false;
            };image.src=reader.result;};reader.readAsDataURL(file);
        }
        function scrollToActivity(name){var el=document.getElementById('de-activity-'+name);if(el){el.scrollIntoView({behavior:'smooth',block:'start'});var heading=el.querySelector('h2');if(heading){heading.setAttribute('tabindex','-1');heading.focus({preventScroll:true});}}}
        function saveEvent() { if(data.imageBusy || data.busy)return; var input = clone(data.form);if(screen==='editor'){input.localStart=data.pickerDates.start;input.localEnd=data.pickerDates.end;input.localRsvpDeadline=data.pickerDates.rsvpDeadline;delete input.templateSnapshot;}if (eventId) input.revision = data.revision; return work(call('events', 'SaveEvent', input), function (e) { data.event = e; data.revision = e.revision; data.form=clone(e.draft||data.form);if(data.form.design)data.form.design=normalDesign(data.form.design);if(screen==='editor')hydrateDates();data.notice = 'Your invitation draft is saved.';if(!eventId){eventId=e.id;data.eventId=e.id;query.set('eventId',e.id);history.replaceState(null,'',location.pathname+location.search+location.hash.split('?')[0]+'?'+query.toString());}if(screen==='editor')data.editorStep='review'; }); }

        function transition(status) { if (['cancelled', 'archived'].indexOf(status) >= 0 && !window.confirm('Set this event to ' + status + '? Guest actions may close immediately.')) return; work(call('events', 'Transition', { status: status, revision: data.revision }), function (e) { data.event = e; data.revision = e.revision; data.notice = 'Event is ' + e.status + '.'; }); }
        function moveSection(index, by) { var list = data.form.design.sections; var target = index + by; if (target >= 0 && target < list.length) { var item = list.splice(index, 1)[0]; list.splice(target, 0, item); } }
        function preview() { work(call('events', 'Preview'), function (r) { data.form = r.invitation; data.notice = 'Private draft preview. Guests continue to see the last publication.'; var el = document.querySelector('.de-preview'); if (el) el.scrollIntoView({ behavior: 'smooth' }); }); }
        function loadGuests() { return call('guests', 'Guests').then(function (r) { data.event.parties = r.parties; data.guests = r.guests; data.revision = r.revision; }); }
        function addParty() { var input = clone(data.partyForm); input.names = input.names.split('\n').map(function (s) { return s.trim(); }).filter(Boolean); input.label = input.names[0] || ''; input.revision = data.revision; work(call('guests', 'AddParty', input), function () { data.partyForm.names = ''; data.notice = 'Invitation party added.'; loadGuests(); }); }
        function selectParty() { var id = data.selectedParty; var p = (data.event.parties || []).filter(function (p) { return p.id === id; })[0]; data.party = p ? { id: p.id, label: p.label, maxAttendees: p.maxAttendees, attendees: clone(data.guests.filter(function (g) { return g.partyId === id; })) } : null; }
        function respondParty() { work(call('guests', 'Respond', { partyId: data.party.id, attendees: data.party.attendees, revision: data.revision }), function () { data.notice = 'Response recorded.'; loadGuests(); }); }
        function rotateLink(id) { work(call('guests', 'RotateInvitation', { partyId: id }), function (r) { data.link = r.url; data.notice = r.warning; showQr(r.url); }); }
        function revokeLink(id) { work(call('guests', 'RotateInvitation', { partyId: id, revokeOnly: true }), function () { data.notice = 'Invitation access revoked.'; }); }
        function sendInvite(id) { work(call('guests', 'QueueInvitation', { partyId: id, operation: randomKey() }), function () { data.notice = 'Invitation queued. The worker will send it using tenant SMTP.'; }); }
        function readCsv(ev) { var f = ev.target.files[0]; if (!f) return; var reader = new FileReader(); reader.onload = function () { data.csv = String(reader.result); data.importPreview = null; }; reader.readAsText(f); }
        function previewImport() { work(call('guests', 'PreviewImport', { csv: data.csv, duplicatePolicy: data.duplicatePolicy }), function (r) { data.importPreview = r; }); }
        function applyImport() { work(call('guests', 'ApplyImport', { csv: data.csv, duplicatePolicy: data.duplicatePolicy, confirmed: true }), function (r) { data.notice = r.imported + ' parties imported.'; data.importPreview = null; loadGuests(); }); }
        function download(name, text, mime) { var url = URL.createObjectURL(new Blob([text], { type: mime })); var a = document.createElement('a'); a.href = url; a.download = name; a.click(); setTimeout(function () { URL.revokeObjectURL(url); }, 1000); }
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
        function modalKeys(e){if(!data.seatingModal)return;if(e.key==='Escape'){e.preventDefault();closeSeatingModal();return;}if(e.key==='Tab'){var dialog=document.querySelector('.de-seating-modal');if(!dialog)return;var items=dialog.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]');if(!items.length)return;var first=items[0],last=items[items.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}}
        function showSeatingModal(type){modalReturnFocus=document.activeElement;data.seatingModal=type;data.confirmSeatingDelete=false;data.error='';document.addEventListener('keydown',modalKeys);setTimeout(function(){var input=document.querySelector('.de-seating-modal input,.de-seating-modal select');if(input)input.focus();},0);}
        function closeSeatingModal(force){if(data.busy&&force!==true)return;data.seatingModal='';data.confirmSeatingDelete=false;document.removeEventListener('keydown',modalKeys);if(modalReturnFocus&&modalReturnFocus.focus)modalReturnFocus.focus();}
        function openTable(){data.tableForm={tableId:null,number:data.nextTableNumber,count:1,label:'',shape:'round',capacity:8,sectionId:data.activeSection==='__none'?'':data.activeSection,x:240,y:240,rotation:0,vip:false,accessibleText:'',releaseOccupied:false,seatStart:1,seatPrefix:'',operation:randomKey()};showSeatingModal('table');}
        function openRows(){data.rowForm={rows:4,seatsPerRow:10,firstRow:'A',startNumber:1,numbering:'perRow',sectionId:data.activeSection==='__none'?'':data.activeSection,accessible:false,operation:randomKey()};showSeatingModal('rows');}
        function editTable(t){data.tableForm=Object.assign({count:1,releaseOccupied:false,seatStart:1,seatPrefix:'',operation:randomKey()},clone(t),{tableId:t.id,accessibleText:t.seats.map(function(s,i){return s.accessible?i+1:null;}).filter(Boolean).join(', ')});showSeatingModal('table');}
        function openSection(section){data.sectionForm=section?Object.assign({},clone(section),{moveToUnsectioned:false}):{id:null,label:'',color:'#54866a',moveToUnsectioned:false};showSeatingModal('section');}
        function openGroup(group){data.groupForm=group?{id:group.id||null,originalLabel:group.label,label:group.label,color:group.color||'#53765e',sectionId:group.sectionId||'',keepTogether:group.keepTogether!==false,guestIds:data.guests.filter(function(g){return g.group.toLowerCase()===group.label.toLowerCase();}).map(function(g){return g.id;})}:{id:null,originalLabel:'',label:'',color:'#53765e',sectionId:'',keepTogether:true,guestIds:[]};data.groupGuestSearch='';showSeatingModal('group');}
        function selectVisibleGroupMembers(){data.guests.filter(function(g){return !data.groupGuestSearch||g.name.toLowerCase().indexOf(data.groupGuestSearch.toLowerCase())>=0;}).forEach(function(g){if(data.groupForm.guestIds.indexOf(g.id)<0)data.groupForm.guestIds.push(g.id);});}
        function seatingMutation(input,message){input.layoutRevision=data.layoutRevision;input.revision=data.revision;return work(call('seating','SaveTable',input).then(function(result){closeSeatingModal(true);return loadPlan().then(function(){data.autoPlan=null;data.notice=message;return result;});}));}
        function tableInput(){var t=clone(data.tableForm);t.accessibleSeats=t.accessibleText.trim()?t.accessibleText.split(',').map(function(n){return Number(n.trim());}):[];t.action=t.tableId?'table':'addTables';if(!t.tableId)delete t.tableId;return t;}
        function saveTable(){return seatingMutation(tableInput(),data.tableForm.tableId?'Table details saved.':'Your numbered tables are ready. Select a table to assign guests.');}
        function deleteTable(){if(!data.confirmSeatingDelete){data.confirmSeatingDelete=true;return;}var input=tableInput();input.action='table';input.delete=true;return seatingMutation(input,'Table removed. Released guests are back in the unseated list.');}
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
        function issueAdmission(g) { work(call('checkin', 'IssueAdmission', { guestId: g.id }), function (r) { data.link = r.url; showQr(r.url); }); }
        function reverseCheckin(c) { var reason = window.prompt('Reason for reversing this check-in:'); if (reason) work(call('checkin', 'Reverse', { checkinId: c.id, reason: reason }), load); }
        function saveMember() { var input = clone(data.memberForm); input.revision = data.revision; work(call('events', 'Member', input), function () { data.notice = 'Event access updated.'; load(); }); }
        function removeMember(m) { work(call('events','Member',{profileId:m.profileId,remove:true,revision:data.revision}),function(){data.notice='Event access removed.';load();}); }
        function retryJob(j) { work(call('events', 'RetryJob', { jobId: j.id }), function () { data.notice = 'Job queued for retry.'; load(); }); }
        function deleteEvent() { var title = window.prompt('This removes private event records and retains an audit tombstone. Type the event title to confirm:'); if (!title) return; work(call('events', 'DeleteEvent', { revision: data.revision, confirmation: title, keepDriveFiles: true }), function () { navigate('dashboard'); }); }
        function showShare() { data.link = location.origin + location.pathname.replace(/\/admin\/?$/, '/') + '#/app/davvag-events/invitation?eventId=' + encodeURIComponent(eventId); data.notice = data.form.privacy === 'private' ? 'For private events, generate a party invitation link from Guests.' : 'Share this published invitation.'; showQr(data.link); }
        function showQr(value) { data.qr = value; setTimeout(function () { var el = document.querySelector('.de-qr'); if (el && window.QRCode) { el.innerHTML = ''; new QRCode(el, { text: value, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M }); el.removeAttribute('title'); } }, 50); }
        function copyLink() { if (navigator.clipboard) navigator.clipboard.writeText(data.link).then(function () { data.notice = 'Link copied.'; }).catch(function () { data.notice = 'Select and copy the link above.'; }); else data.notice = 'Select and copy the link above.'; }
        function loadPublic() {
            if (!eventId) return Promise.reject(new Error('Open an event invitation link.'));
            if (screen === 'tickets' && query.get('admission')) { data.scan = query.get('admission'); return call('sales', 'Admission', { admission: data.scan }).then(function (r) { data.admission = r; showQr(location.href); }); }
            if (screen === 'tickets' && query.get('orderId')) return displayTickets();
            return call('public', 'Invitation').then(function (r) { data.event = r; data.form = r.invitation; data.party = r.party || null; if (data.party) data.uploadForm.uploader = data.party.label; if (screen === 'wall' || screen === 'invitation') pollWall(); if (data.form.modules.tickets) return call('sales', 'Types').then(function (r) { data.ticketTypes = r.types; }); });
        }
        function exchange(secret) { return call('public', 'Exchange', { credential: secret }).then(function () { query.delete('credential'); history.replaceState(null, '', location.pathname + location.search + location.hash.split('?')[0] + '?' + query.toString()); }); }
        function unlock() { work(call('public', 'Unlock', { gateCode: data.form.gateCode }), function () { load(); }); }
        function respond() { work(call('public', 'Respond', { attendees: data.party.attendees, operation: data.operation }), function (r) { data.party = r; data.operation = randomKey(); data.notice = 'Thank you. Your response has been saved.'; }); }
        function addPlusOne() { if (data.party.attendees.length < data.party.maxAttendees) data.party.attendees.push({ id: '', name: '', rsvp: 'Attending', dietary: '', accessibility: '', accessible: false }); }
        function lookupSeat() { work(call('public', 'Seat', { name: data.search }), function (r) { data.assignments = r.seats; data.notice = r.seats.length ? 'Your seat is ready below.' : 'Your host has not assigned a seat yet.'; }); }
        function calendar() { work(call('public', 'Calendar'), function (r) { download(r.filename, r.content, 'text/calendar'); }); }
        function hasSection(name) { return data.form.design && data.form.design.sections.indexOf(name) >= 0; }
        function pollWall() { clearTimeout(timer); if (disposed || document.hidden || !data.event || !data.form.modules || !data.form.modules.greetings) return; call('greetings', 'Wall', { offset: data.wallOffset }).then(function (r) { data.greetings = r.greetings; data.wallNext = r.nextOffset; data.wallState = ''; timer = setTimeout(pollWall, r.pollSeconds * 1000); }).catch(function () { data.wallState = 'Reconnecting to the memory wall…'; timer = setTimeout(pollWall, 10000); }); }
        function wallPage(offset) { data.wallOffset = offset; pollWall(); }
        function submitGreeting() { var input = clone(data.greetingForm); input.operation = data.operation; work(call('greetings', 'Submit', input), function (r) { data.greetingForm.message = ''; data.operation = randomKey(); data.notice = r.status === 'pending' ? 'Your message is waiting for host approval.' : 'Your message is on the memory wall.'; pollWall(); }); }
        function checkout() { var input = clone(data.checkoutForm); input.attendees = input.names.split('\n').map(function (n) { return n.trim(); }).filter(Boolean); input.operation = data.operation; work(call('sales', 'Checkout', input), function (r) { if (r.retrieval) sessionStorage.setItem('davvag-order-' + r.id, r.retrieval); if (r.checkoutUrl) location.assign(r.checkoutUrl); else { query.set('orderId', r.id); navigate('tickets', eventId); location.hash = '#/app/davvag-events/tickets?eventId=' + eventId + '&orderId=' + r.id; } }); }
        function displayTickets() { var id = query.get('orderId'); return call('sales', 'DisplayTickets', { orderId: id, retrieval: sessionStorage.getItem('davvag-order-' + id) }).then(function (r) { data.order = r; if (r.tickets.length) showQr(r.tickets[0].url); }); }
        function money(minor, currency) { try { return new Intl.NumberFormat(undefined, { style: 'currency', currency: currency }).format(minor / Math.pow(10, new Intl.NumberFormat(undefined, { style: 'currency', currency: currency }).resolvedOptions().maximumFractionDigits)); } catch (e) { return minor + ' minor units ' + currency; } }
        function date(value, timezone) { if (!value) return ''; try { return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short', timeZone: timezone || data.form.timezone || 'UTC' }).format(new Date(value)); } catch (e) { return value; } }
    };
})();
