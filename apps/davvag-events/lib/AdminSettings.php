<?php
namespace davvag_events;

/** Tenant settings use a reserved record in the existing protected, atomic store. */
final class AdminSettings {
    const OWNER='__davvag_events_admin_settings__';
    public static function record() {
        // Domain helpers also run without a framework/tenant in standalone tools.
        if(!defined('DATASTORE_DOMAIN'))return ['revision'=>0,'state'=>[]];
        return Store::connection(self::OWNER);
    }
    public static function authorize() {
        $user=Identity::user();
        if(($user->group??'')!=='sysadmin')Support::fail('FORBIDDEN','Only system administrators can change Events admin settings.',403);
        return $user;
    }
    public static function occasions($record=null) {
        $labels=['wedding'=>'Wedding','birthday'=>'Birthday','business'=>'Business party','corporate'=>'Corporate gathering','ticketed'=>'Ticketed event'];
        $out=[];foreach($labels as $id=>$label)$out[]=['id'=>$id,'label'=>$label,'active'=>true,'builtin'=>true];
        $record=$record??self::record();
        return array_merge($out,$record['state']['occasions']??[]);
    }
    public static function occasionIds($activeOnly=false) {
        return array_column(array_values(array_filter(self::occasions(),function($o)use($activeOnly){return !$activeOnly||$o['active'];})),'id');
    }
    public static function keyStatus() {
        try{Support::key();return ['ready'=>true,'message'=>'Encryption is ready.'];}
        catch(Fault $e){return ['ready'=>false,'message'=>$e->getMessage()];}
    }
    public static function google($record=null,$decrypt=false) {
        $record=$record??self::record();$saved=$record['state']['google']??null;
        if($saved!==null)return ['clientId'=>$saved['clientId'],'clientSecret'=>$decrypt?Support::decrypt($saved['clientSecret']):$saved['clientSecret'],'redirectUri'=>$saved['redirectUri'],'source'=>'admin'];
        return ['clientId'=>getenv('DAVVAG_EVENTS_GOOGLE_CLIENT_ID')?:'','clientSecret'=>getenv('DAVVAG_EVENTS_GOOGLE_CLIENT_SECRET')?:'','redirectUri'=>getenv('DAVVAG_EVENTS_GOOGLE_REDIRECT_URI')?:'','source'=>'environment'];
    }
    public static function view($record=null) {
        self::authorize();$record=$record??self::record();$google=self::google($record);$key=self::keyStatus();
        return ['access'=>HostAccess::policy($record),'featureRegistry'=>HostAccess::registry(),'revision'=>(int)$record['revision'],'occasions'=>self::occasions($record),'fonts'=>Fonts::catalogue($record,true),'google'=>[
            'clientId'=>$google['clientId'],'clientSecret'=>'','hasSecret'=>$google['clientSecret']!=='','redirectUri'=>Drive::redirectUri(),
            'expectedRedirectUri'=>Drive::redirectUri(),'source'=>$google['source'],'keyReady'=>$key['ready'],'keyMessage'=>$key['message'],
            'configured'=>$google['clientId']!==''&&$google['clientSecret']!==''&&$google['redirectUri']===Drive::redirectUri()&&$key['ready']]];
    }
    public static function save($in) {
        $user=self::authorize();$record=self::record();
        if(Support::integer($in['revision']??-1,0,2147483647)!==(int)$record['revision'])Support::fail('CONFLICT','Admin settings changed. Refresh before saving.',409);
        $section=Support::choice($in['section']??'',['google','occasions','fonts','access']);
        if($section==='access')$record['state']['access']=HostAccess::validate($in['access']??null);
        elseif($section==='fonts')Fonts::updateSystem($record,$in);
        elseif($section==='google'){
            $input=$in['google']??[];$old=self::google($record);
            $id=Support::text($input['clientId']??'',250,true);
            if(!preg_match('/^[A-Za-z0-9._-]+\.apps\.googleusercontent\.com$/D',$id))Support::fail('GOOGLE_CLIENT','Enter a Google OAuth web application client ID.');
            $redirect=Support::text($input['redirectUri']??'',1000,true);
            if($redirect!==Drive::redirectUri())Support::fail('DRIVE_REDIRECT','Use the exact OAuth redirect URI shown on this page.');
            $secret=Support::text($input['clientSecret']??'',4096);
            if($secret===''){
                if($id!==$old['clientId']||$old['clientSecret']==='')Support::fail('GOOGLE_SECRET','Enter the client secret for this Google client ID.');
                $encrypted=$old['source']==='admin'?$old['clientSecret']:Support::encrypt($old['clientSecret']);
            }else $encrypted=Support::encrypt($secret);
            $record['state']['google']=['clientId'=>$id,'clientSecret'=>$encrypted,'redirectUri'=>$redirect];
        }else{
            $rows=$in['occasions']??null;
            if(!is_array($rows)||count($rows)>100)Support::fail('OCCASIONS','Use at most 100 custom occasions.');
            $old=$record['state']['occasions']??[];$existing=array_column($old,null,'id');$ids=Domain::OCCASIONS;$labels=array_map(function($o){return mb_strtolower($o['label']);},array_filter(self::occasions($record),function($o){return !empty($o['builtin']);}));$next=[];
            foreach($rows as $row){
                if(!is_array($row))Support::fail('OCCASIONS','Enter a valid occasion.');
                $label=Support::text($row['label']??'',80,true);$id=Support::text($row['id']??'',60);
                if($id==='')$id='occasion-'.Support::id();
                elseif(!isset($existing[$id]))Support::fail('OCCASIONS','Refresh before editing an unknown occasion.');
                if(in_array($id,$ids,true)||in_array(mb_strtolower($label),$labels,true))Support::fail('OCCASIONS','Each occasion must have a unique name.');
                $ids[]=$id;$labels[]=mb_strtolower($label);$next[]=['id'=>$id,'label'=>$label,'active'=>($row['active']??true)===true,'builtin'=>false];
            }
            foreach($existing as $id=>$row)if(!in_array($id,$ids,true))Support::fail('OCCASIONS','Disable an existing occasion instead of removing it, so saved invitations remain available.');
            $record['state']['occasions']=$next;
        }
        $record['state']['updatedBy']=(string)$user->userid;$record['state']['updatedAt']=Support::now();
        Store::saveConnection($record);return self::view($record);
    }
}
