WEBDOCK.component().register(function(exports){
    var bindData = {
        i_profile:{},
        InvItems:[{itemid:0,name:"",uom:"",qty:0,price:parseFloat("0").toFixed(2),total:parseFloat("0").toFixed(2),selected:null}],
        products:[],
        subtotal:0,
        tax:0,
        taxamount:0,
        total:0,
        date:new Date(),
        duedate:new Date(),
        invoiceSave:false,
        InvoiceToSave:{invoiceNo:0,InvoiceItems:[]},
        canCancel:false,
        canceling:false,
        cancelNotice:"",
        invoiceCancelled:false,
        popupMode:false
    };

    

    var vueData = {
        onReady: function(scope,popupInstance){
            initializeComponent(popupInstance);
        },
        data:bindData,
        methods: {
            navigateBack: function(){
                if (bindData.canceling) { return; }
                if (bindData.popupMode && exports.Complete) { exports.Complete({status:"cancelled"}); return; }
                handler1 = exports.getShellComponent("soss-routes");
                handler1.appNavigate("..");
            },
            print:function(){
                var prtContent=document.getElementById("printcontent");
                var WinPrint = window.open('', '', 'left=0,top=0,width=800,height=900,toolbar=0,scrollbars=0,status=0');
                WinPrint.document.open('text/html');
                var profileStyles = new URL("components/profileapp.v1/profile-style/file/profile-common.css?v=0.3", window.location.href).href;
                WinPrint.document.write('<!doctype html><html><head><meta charset="utf-8"><title>Invoice</title><link href="https://netdna.bootstrapcdn.com/bootstrap/3.1.0/css/bootstrap.min.css" rel="stylesheet"><link href="'+profileStyles+'" rel="stylesheet"></head><body><div class="profile-v1-app profile-transaction profile-print" style="margin: 30px;">'+prtContent.innerHTML+'</div></body></html>');
                WinPrint.document.close();
                WinPrint.focus();
                setTimeout(function(){ WinPrint.print();WinPrint.close(); }, 3000);
            },
            cancelInvoice:cancelInvoice
        }
    }
    
    exports.vue = vueData;
    exports.onReady = function(element){
    }
  
    var profileHandler;
    var pInstance;

    function numberValue(value){
        var amount = parseFloat(value || 0);
        return isNaN(amount) ? 0 : amount;
    }

    function isCancelledInvoice(invoice){
        var status = invoice && invoice.status ? invoice.status.toString().toLowerCase() : "";
        return status === "cancelled" || status === "canceled" || status === "deleted" || status === "void";
    }

    function invoicePaidAmount(invoice){
        if(!invoice){
            return 0;
        }
        var paid = numberValue(invoice.paidamount);
        var total = numberValue(invoice.total);
        var balance = invoice.balance === undefined || invoice.balance === null || invoice.balance === "" ? total : numberValue(invoice.balance);
        if(total > 0 && balance < total){
            paid = Math.max(paid,total - balance);
        }
        return paid;
    }

    function canCancelInvoice(invoice){
        if(!invoice || !invoice.invoiceNo || isCancelledInvoice(invoice)){
            return false;
        }
        var paymentComplete = invoice.PaymentComplete ? invoice.PaymentComplete.toString().toUpperCase() : "N";
        if(paymentComplete === "Y" || paymentComplete === "C"){
            return false;
        }
        return invoicePaidAmount(invoice) <= 0.009;
    }

    function notify(message,type){
        if(window.$ && $.notify){
            $.notify(message,type);
        }else{
            alert(message);
        }
    }

    function responseError(response,fallback){
        if(response && response.result){
            if(response.result.error){
                return response.result.error;
            }
            if(typeof response.result === "string"){
                return response.result;
            }
        }
        return fallback;
    }

    function setLoadedInvoice(invoice,details,allowCancel){
        bindData.InvoiceToSave=invoice || {invoiceNo:0,InvoiceItems:[]};
        if (invoice && invoice.billingEstimateId && invoice.detailsString) {
            try {
                var workLines = typeof invoice.detailsString === "string" ? JSON.parse(invoice.detailsString) : invoice.detailsString;
                if (Array.isArray(workLines) && workLines.length) { details = workLines; }
            } catch (_) {}
        }
        bindData.InvoiceToSave.InvoiceItems=details || [];
        bindData.invoiceSave=!!invoice;
        bindData.invoiceCancelled=isCancelledInvoice(bindData.InvoiceToSave);
        bindData.canCancel=false;
        bindData.cancelNotice="";

        if(!invoice || !invoice.invoiceNo){
            return;
        }
        if(allowCancel === false){
            bindData.cancelNotice="Pending invoices cannot be cancelled from this view.";
            return;
        }
        if(bindData.invoiceCancelled){
            bindData.cancelNotice="Invoice has been cancelled.";
            return;
        }
        if(canCancelInvoice(invoice)){
            bindData.canCancel=true;
        }else{
            bindData.cancelNotice="Paid invoices cannot be cancelled.";
        }
    }

    function cancelInvoice(){
        if(bindData.canceling){
            return;
        }
        if(!bindData.canCancel){
            notify(bindData.cancelNotice || "Only unpaid invoices can be cancelled.","warn");
            return;
        }
        if(!confirm("Cancel this unpaid invoice and reverse ledger and inventory balances?")){
            return;
        }
        bindData.canceling=true;
        profileHandler.services.InvoiceCancelation({id:bindData.InvoiceToSave.invoiceNo})
        .then(function(response){
            bindData.canceling=false;
            if(response.success){
                setLoadedInvoice(response.result,response.result && response.result.InvoiceItems ? response.result.InvoiceItems : bindData.InvoiceToSave.InvoiceItems);
                notify("Invoice has been cancelled.","success");
                if (bindData.popupMode && exports.Complete) {
                    exports.Complete({status:"invoice-cancelled",invoiceNo:bindData.InvoiceToSave.invoiceNo,invoice:bindData.InvoiceToSave});
                }
            }else{
                notify(responseError(response,"Invoice cancellation failed."),"error");
            }
        })
        .error(function(error){
            bindData.canceling=false;
            notify(responseError(error && error.responseJSON ? error.responseJSON : null,"Invoice cancellation failed."),"error");
            console.log(error && error.responseJSON ? error.responseJSON : error);
        });
    }

    function initializeComponent(popupInstance){
        if (!document.getElementById("profileapp-v1-shared-style")) {
            var link = document.createElement("link"); link.id = "profileapp-v1-shared-style"; link.rel = "stylesheet";
            link.href = "components/profileapp.v1/profile-style/file/profile-common.css?v=0.3";
            document.head.appendChild(link);
        }
        pInstance = exports.getShellComponent("soss-routes");
        // Routed onReady receives a jQuery renderDiv, whose data() method is
        // callable. Only an internal-call input object belongs to a popup.
        var popupData = popupInstance && popupInstance.status === "internalcall" && popupInstance.data && typeof popupInstance.data === "object" && !Array.isArray(popupInstance.data) ? popupInstance.data : null;
        var inputData = exports.dataObject && typeof exports.dataObject === "object" && !Array.isArray(exports.dataObject) && Object.keys(exports.dataObject).length ? exports.dataObject : null;
        var routeData = popupData || inputData || (pInstance && pInstance.getInputData ? pInstance.getInputData() || {} : {});
        bindData.popupMode = !!(popupInstance && popupInstance.status === "internalcall") || routeData.mode === "view";
        profileHandler = exports.getComponent("profile");
        if(routeData.tid!=null){
            var query=[{storename:"orderheader",search:"invoiceNo:"+routeData.tid},{storename:"orderdetails",search:"invoiceNo:"+routeData.tid}];
                    profileHandler.services.q(query)
                    .then(function(r){
                        console.log(JSON.stringify(r));
                        if(r.success){
                            if(r.result.orderheader.length!=0){
                                setLoadedInvoice(r.result.orderheader[0],r.result.orderdetails);
                            }
                            return;
                            //calcTotals();
                            
                        }
                    })
                    .error(function(error){
                        console.log(error.responseJSON);
            });
            //getProfilebyID(routeData.id)
        }

        if(routeData.xid!=null){
            var menuhandler  = exports.getShellComponent("soss-data");
            var query={query:[{storename:"orderheader_pending",search:"invoiceNo:"+routeData.xid},{storename:"orderdetails_pending",search:"invoiceNo:"+routeData.xid}]};
                 menuhandler.services.qcrossdomain(query)
                    .then(function(r){
                        console.log(JSON.stringify(r));
                        if(r.success){
                            if(r.result.orderheader_pending.length!=0){
                                setLoadedInvoice(r.result.orderheader_pending[0],r.result.orderdetails_pending,false);
                            }
                            return;
                            //calcTotals();
                            
                        }
                    })
                    .error(function(error){
                        console.log(error.responseJSON);
            });
            //getProfilebyID(routeData.id)
        }
        
    }


   

    
});
