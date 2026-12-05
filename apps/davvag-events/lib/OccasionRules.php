<?php
namespace davvag_events;

/** Snapshot-specific rules. Missing admission fields deliberately retain legacy sales. */
final class OccasionRules {
    public static function snapshot($e,$published=false) {
        $d=($published?$e['published']:$e['draft'])??[];
        $d['contentType']=$d['contentType']??'event';
        $d['attendanceMode']=$d['attendanceMode']??'in_person';
        if(!isset($d['admissionType'])){
            $paid=false;foreach($e['ticketTypes']??[] as $t)if($t['price']>0)$paid=true;
            foreach($e['orders']??[] as $o)if($o['amount']>0)$paid=true;
            $d['admissionType']=$paid?'paid':(($d['privacy']??'private')==='private'?'invite_only':'free');
            $d['legacyAdmission']=true;
        }
        return $d;
    }
    public static function event($e,$published=false) {
        if(self::snapshot($e,$published)['contentType']==='greeting')Support::fail('GREETING_ACTIVITY','Standalone greetings do not support event activities.',409);
    }
    public static function https($value) {
        $v=Support::text($value,2000);if($v==='')return '';$u=parse_url($v);
        if(!$u||($u['scheme']??'')!=='https'||empty($u['host'])||isset($u['user'])||isset($u['pass'])||!filter_var($v,FILTER_VALIDATE_URL)||preg_match('/[\s\\\\]/',$v))Support::fail('JOIN_URL','Enter an HTTPS join URL without embedded credentials.');
        return $v;
    }
    public static function commitments($e) {
        foreach($e['tickets'] as $t)if($t['status']==='issued')return true;
        foreach($e['orders'] as $o)if((in_array($o['status'],['holding','checkout'],true)&&$o['expires']>Support::now())||($o['amount']>0&&!in_array($o['status'],['refunded','cancelled','expired'],true)))return true;
        return false;
    }
    public static function edit(&$e,&$d,$in) {
        $old=self::snapshot($e);
        foreach(['contentType'=>['event','greeting'],'attendanceMode'=>['online','in_person'],'admissionType'=>['free','paid','invite_only']] as $k=>$choices)if(isset($in[$k])){
            $v=Support::choice($in[$k],$choices);
            // A normalized legacy form must explicitly opt in to conversion.
            if($k==='admissionType'&&!empty($old['legacyAdmission'])&&empty($in['convertAdmission']))continue;
            $d[$k]=$v;if($k==='admissionType')unset($d['legacyAdmission']);
        }
        if(!empty($in['convertAdmission'])){$d['admissionType']=Support::choice($in['admissionType']??$old['admissionType'],['free','paid','invite_only']);unset($d['legacyAdmission']);}
        $type=$d['contentType']??'event';$mode=$d['attendanceMode']??'in_person';$admission=$d['admissionType']??$old['admissionType'];
        if(($type!==$old['contentType']||$admission!==$old['admissionType']||(!empty($in['convertAdmission'])&&!empty($old['legacyAdmission'])))&&self::commitments($e))Support::fail('ADMISSION_COMMITMENTS','Resolve active checkout holds, issued admissions and paid/refund obligations before converting this occasion.',409);
        if($type!==$old['contentType']&&(count($e['greetingRecipients']??[])||count($e['parties'])||count($e['greetings'])||count($e['media'])||count($e['jobs'])))Support::fail('TYPE_COMMITMENTS','Create a separate greeting or resolve existing guests, media and queued work before changing content type.',409);
        if(($mode!==$old['attendanceMode']||$type==='greeting')&&count($e['assignments']))Support::fail('SEATING_COMMITMENTS','Release seating assignments before changing attendance format or content type.',409);
        foreach(['joinUrl'=>2000,'platform'=>120,'joiningInstructions'=>2000,'sender'=>240,'recipient'=>240] as $k=>$max)if(array_key_exists($k,$in))$d[$k]=$k==='joinUrl'?self::https($in[$k]):Support::text($in[$k],$max);
        if($type==='greeting'){
            foreach($d['modules'] as $k=>$v)$d['modules'][$k]=false;
            foreach($d['windows'] as $k=>$v)$d['windows'][$k]=false;
            $d['design']['sections']=['message'];
        }elseif($mode==='online')$d['modules']['seating']=false;
        if($type==='event'&&empty($d['legacyAdmission'])){
            if($admission==='paid')$d['modules']['tickets']=true;
            if($admission==='invite_only')$d['modules']['tickets']=false;
            if($admission!=='paid')foreach($e['ticketTypes'] as $t)if($t['price']>0)Support::fail('ADMISSION_PRICE','Remove positive-price ticket options before switching to non-paid admission.',409);
        }
    }
    public static function ready($e) {
        $d=self::snapshot($e);
        if(!$d['title'])Support::fail('PUBLISH','Add a title before continuing.');
        if($d['contentType']==='greeting'){
            if($d['privacy']==='private')Support::fail('GREETING_SHARING','Choose link sharing or an access code for this standalone greeting. Personal event invitations are not available for greetings.');
            return;
        }
        if(!$d['start']||!$d['end']||$d['end']<=$d['start'])Support::fail('PUBLISH','Add valid start and end dates before continuing.');
        if($d['attendanceMode']==='online'){
            if(!self::https($d['joinUrl']??''))Support::fail('PUBLISH','Add an HTTPS join URL before continuing.');
        }elseif(!$d['venue']||!$d['address'])Support::fail('PUBLISH','Add a venue name and address before continuing.');
    }
    public static function sales($e,$partyId=null) {
        self::event($e,true);$d=self::snapshot($e,true);
        if(empty($d['legacyAdmission'])&&$d['admissionType']==='invite_only')Support::fail('INVITATION_ONLY','This event accepts personal invitation responses; public checkout is unavailable.',403);
    }
    public static function seating($e,$cleanup=false) {
        self::event($e);if(self::snapshot($e)['attendanceMode']==='online')Support::fail('ONLINE_SEATING','Online events do not support seating changes.',409);
        if(!$cleanup)HostAccess::requireFeature($e['ownerProfile'],'seating');
    }
    /** Join data is returned only by this protected projection, never inside invitation. */
    public static function join($e,$admission=null) {
        self::event($e,true);Domain::publicView($e);Domain::gate($e);$d=self::snapshot($e,true);
        if($d['attendanceMode']!=='online')Support::fail('JOIN','This event takes place in person.',409);
        $party=null;try{$party=Domain::capability($e,'rsvp')['reference'];}catch(Fault $f){}
        $allowed=false;
        if($d['admissionType']==='invite_only'&&empty($d['legacyAdmission']))$allowed=$party!==null;
        else {
            $ids=[];
            if($party!==null)foreach($e['guests'] as $g)if($g['partyId']===$party&&$g['rsvp']==='Attending')$ids[]=$g['id'];
            if($admission){$a=Admission::resolve($e,$admission);$ids[]=$a['guest']['id'];}
            foreach($e['orders'] as $o)if($o['status']==='issued'){
                try{Ticketing::orderAccess($e,$o['id']);foreach($o['attendees'] as $id)$ids[]=$id;}catch(Fault $f){}
            }
            if($d['admissionType']==='paid'||!empty($d['modules']['tickets'])){
                foreach($e['tickets'] as $t)if($t['status']==='issued'&&in_array($t['guestId'],$ids,true))foreach($e['orders'] as $o)if($o['id']===$t['orderId']&&$o['status']==='issued'&&($o['amount']===0||(!empty($o['paymentId'])&&$o['paymentId']!=='free')))$allowed=true;
            }else $allowed=count($ids)>0;
        }
        if(!$allowed)Support::fail('JOIN_ACCESS','Confirm your response or open your verified admission before joining.',403);
        return ['url'=>self::https($d['joinUrl']??''),'platform'=>$d['platform']??'','instructions'=>$d['joiningInstructions']??''];
    }
    public static function publicSnapshot($e) {
        $d=self::snapshot($e,true);unset($d['gateHash'],$d['joinUrl'],$d['joiningInstructions']);
        if($d['contentType']==='greeting'){$d['start']='';$d['end']='';$d['venue']='';$d['address']='';$d['maps']='';$d['rsvpDeadline']=null;$d['design']['sections']=['message'];}
        elseif($d['attendanceMode']==='online'){$d['venue']='Online';$d['address']='';$d['maps']='';}
        return $d;
    }
}
