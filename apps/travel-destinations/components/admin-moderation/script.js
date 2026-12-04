WEBDOCK.component().register(function(exports){
    exports.onReady = function () {
        var id = "travel-destinations-common-css", href = "components/travel-destinations/travel-style/file/travel-destinations.css?v=0.7.2";
        var link = document.getElementById(id);
        if (!link) {
            link = document.createElement("link"); link.id = id; link.rel = "stylesheet";
            link.href = href; document.head.appendChild(link);
        } else if (link.getAttribute("href") !== href) { link.href = href; }
    };

    var api,router;var state={authorized:false,loading:true,error:"",notice:"",queues:{},actionKey:null,adminForm:"collection",collectionForm:{title:"",slug:"",summary:"",destination_ids:"",is_featured:true,publication_status:"Published"},availabilityForm:{destination_id:"",provider_type:"manual",availability_status:"Contact",inventory_summary:"",price_from:"",currency_code:"LKR",booking_url:""},translationForm:{destination_id:"",language_code:"si",name:"",short_summary:"",description_markdown:""},queueDefinitions:[
        {key:"destinations",title:"Destination submissions",method:"ApproveSubmission",actions:[{label:"Approve",method:"ApproveSubmission"},{label:"Return",method:"ReturnSubmission"},{label:"Reject",method:"RejectSubmission"}]},
        {key:"media",title:"Photos",method:"ApproveMedia",actions:[{label:"Approve",status:"Approved"},{label:"Reject",status:"Rejected"}]},
        {key:"reviews",title:"Reviews",method:"ModerateReview",actions:[{label:"Approve",status:"Approved"},{label:"Reject",status:"Rejected"}]},
        {key:"comments",title:"Comments",method:"ModerateComment",actions:[{label:"Approve",status:"Approved"},{label:"Reject",status:"Rejected"}]},
        {key:"conditions",title:"Condition reports",method:"ModerateCondition",actions:[{label:"Approve",status:"Approved"},{label:"Reject",status:"Rejected"}]},
        {key:"reports",title:"User reports",method:"ResolveReport",actions:[{label:"Resolve",status:"Resolved"},{label:"Dismiss",status:"Dismissed"}]},
        {key:"routes",title:"Routes",method:"ModerateDestinationRoute",actions:[{label:"Approve",status:"Approved"},{label:"Reject",status:"Rejected"}]},
        {key:"visits",title:"Verified visit claims",method:"ModerateVerifiedVisit",actions:[{label:"Verify",status:"Verified"},{label:"Reject",status:"Rejected"}]},
        {key:"guides",title:"Guide profiles",method:"VerifyGuideProfile",actions:[{label:"Verify",status:"Verified"},{label:"Reject",status:"Rejected"}]}
    ]};var viewState=state;
    exports.vue={data:state,methods:{load:load,navigate:navigate,collection:function(key){return viewState.queues[key]||[];},moderate:moderate,saveCollection:saveCollection,saveAvailability:saveAvailability,saveTranslation:saveTranslation},onReady:function(scope){
        viewState=scope||state;api=exports.getComponent("api");router=exports.getShellComponent("soss-routes");if(!api||!api.services){viewState.loading=false;viewState.error="Destination services are unavailable.";return;}
        api.services.Capabilities({}).then(function(r){viewState.authorized=!!(r&&r.success&&r.result&&r.result.administrator);if(viewState.authorized){load();}else{viewState.loading=false;}}).error(function(){viewState.loading=false;viewState.error="Access could not be verified.";});
    }};
    function load(){viewState.loading=true;viewState.error="";api.services.GetModerationQueue({}).then(function(r){viewState.loading=false;if(r&&r.success){viewState.queues=r.result||{};}else{viewState.error=msg(r,"Queues could not be loaded.");}}).error(function(){viewState.loading=false;viewState.error="Queues could not be loaded.";});}
    function moderate(queue,item,action){if(viewState.actionKey){return;}viewState.actionKey=queue.key+"-"+item.id;var method=action.method||queue.method;var payload={id:item.id,status:action.status,reason:"Moderated from review queue.",resolution_notes:"Reviewed by administrator."};api.services[method](payload).then(function(r){viewState.actionKey=null;if(r&&r.success){load();}else{viewState.error=msg(r,"Moderation action failed.");}}).error(function(){viewState.actionKey=null;viewState.error="Moderation action failed.";});}
    function saveCollection(){var payload=JSON.parse(JSON.stringify(viewState.collectionForm));payload.destination_ids=ids(payload.destination_ids);save("SaveFeaturedCollection",payload,"Featured collection saved.");}function saveAvailability(){save("SaveDestinationAvailability",viewState.availabilityForm,"Availability saved.");}function saveTranslation(){save("SaveDestinationTranslation",viewState.translationForm,"Translation saved.");}function save(method,payload,notice){viewState.error="";api.services[method](payload).then(function(r){if(r&&r.success){viewState.notice=notice;}else{viewState.error=msg(r,"Record could not be saved.");}}).error(function(){viewState.error="Record could not be saved.";});}function ids(value){return String(value||"").split(",").map(function(x){return parseInt(x.trim(),10);}).filter(function(x){return x>0;});}
    function navigate(path){if(router&&router.appNavigate){router.appNavigate(path);}else{window.location.hash="#/app/travel-destinations"+path;}}function msg(r,f){return r&&r.result&&r.result.message?r.result.message:f;}
});
