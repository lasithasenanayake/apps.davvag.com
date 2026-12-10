<?php
namespace davvag_events;

require_once dirname(__DIR__,3).'/plugins/davvag-credits/davvag-credits.php';

/** Purchases use the existing credit ledger; a posted spend is the durable licence. */
final class TemplateCredits {
    private $ledger;
    public function __construct($ledger=null) {
        $this->ledger=$ledger;
    }
    private static function key($profile,$id){return 'event-template:'.(int)$profile.':'.$id;}
    public function owns($profile,$id) {
        // Query through the credit service's database adapter. No parallel wallet or writes.
        return (bool)\DavvagCredits::FindSpend('davvag-events',$profile,$id,'invitation-template',false,'CREDIT',$this->ledger);
    }
    public function status($actor,$templates) {
        $owned=[];foreach($templates as $t)if(($t['priceCredits']??0)>0&&$this->owns($actor['id'],$t['id']))$owned[]=$t['id'];
        return ['available'=>true,'balance'=>\DavvagCredits::Balance('davvag-events',$actor['id'],'CREDIT',$this->ledger)->availableBalance,'owned'=>$owned];
    }
    public function unlock($actor,$in) {
        $t=InvitationTemplates::find(Support::text($in['templateId']??'',80,true),Support::integer($in['templateVersion']??0,1,100000),$actor);
        $price=(int)($t['priceCredits']??0);
        if($price===0||!empty($t['ownedByMe'])||$this->owns($actor['id'],$t['id']))return ['templateId'=>$t['id'],'alreadyUnlocked'=>true];
        foreach(InvitationTemplates::listing() as $latest)if($latest['id']===$t['id']&&$latest['version']!==$t['version'])Support::fail('PRICE_CHANGED','This design was updated. Refresh and review the current version and price.',409);
        // A changed quote always requires another explicit click on the updated price.
        if(Support::integer($in['priceCredits']??-1,0,1000000)!==$price)Support::fail('PRICE_CHANGED','The template price changed. Refresh and review the price.',409);
        \DavvagCredits::Spend('davvag-events',$actor['id'],$price,$t['id'],['programCode'=>'CREDIT','referenceType'=>'invitation-template','idempotencyKey'=>self::key($actor['id'],$t['id']),'description'=>'Unlock invitation template: '.$t['name'],'actorProfileId'=>(int)$actor['id'],'metadata'=>['templateVersion'=>$t['version'],'priceCredits'=>$price]],null,$this->ledger);
        if(!$this->owns($actor['id'],$t['id']))Support::fail('TEMPLATE_REFUNDED','This template purchase was reversed. Contact your administrator to restore access.',409);
        return ['templateId'=>$t['id'],'alreadyUnlocked'=>false];
    }
    public static function assertSelection($actor,$in,$event=null,$credits=null) {
        if(!isset($in['templateId']))return;
        $id=$in['templateId'];$version=(int)($in['templateVersion']??1);
        // A saved snapshot remains available only to its event owner.
        if($event)Identity::authorize($event,$actor,'edit');
        if($event&&($event['draft']['templateId']??'')===$id&&($event['draft']['templateVersion']??0)===$version)return;
        $t=InvitationTemplates::find($id,$version,$actor);
        if(($t['priceCredits']??0)>0&&empty($t['ownedByMe'])&&!($credits??new self())->owns($actor['id'],$id))Support::fail('TEMPLATE_LOCKED','Unlock this template with Davvag credits before saving it.',402);
    }
}
