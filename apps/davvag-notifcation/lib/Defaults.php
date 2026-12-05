<?php
namespace davvag_notification;
final class Defaults {
    public static function install($actor='installer'): array {
        Support::key();Support::baseUrl();$installed=0;
        Store::scope(function()use($actor,&$installed){foreach([
 ['davvag-events-invitation','invitation','Invitation: {{title}}','<p>Hello {{name}},</p><p>You are invited to {{title}}.</p><p><a href="{{url}}">View your invitation</a></p>',"Hello {{name}},\nYou are invited to {{title}}.\n{{url}}",['name'=>['type'=>'text','max'=>240],'title'=>['type'=>'text','max'=>300],'url'=>['type'=>'url','max'=>2000]]],
 ['davvag-events-greeting','greeting','A greeting: {{title}}','<p>Hello {{name}},</p><p>{{message}}</p><p>From {{sender}}</p><p><a href="{{url}}">View your greeting</a></p>',"Hello {{name}},\n{{message}}\nFrom {{sender}}\n{{url}}",['name'=>['type'=>'text','max'=>240],'title'=>['type'=>'text','max'=>300],'sender'=>['type'=>'text','max'=>300,'required'=>false],'message'=>['type'=>'text','max'=>10000],'url'=>['type'=>'url','max'=>2000]]],
 ['notification-test','test','DAVVAG notification test','<p>Hello {{name}}, this is a queued notification test.</p>','Hello {{name}}, this is a queued notification test.',['name'=>['type'=>'text','max'=>240]]]
] as [$id,$purpose,$subject,$html,$text,$schema]){
            if(Store::rows('templates',[Store::eq('template',$id)],1))continue;
            Templates::save(['template'=>$id,'purpose'=>$purpose,'subject'=>$subject,'html'=>$html,'text'=>$text,'schema'=>$schema,'status'=>'published'],$actor);$installed++;
        }});return ['installed'=>$installed];
    }
}
