<?php
namespace davvag_assets;

final class Library {
    public function __construct(private $ledger = null) {}
    public function categories() {
        $names = ['Icons','Illustrations','Photos','Backgrounds','Textures','Logos','Social media','Other'];
        foreach (Data::rows(Data::CATEGORIES, [], 250) as $row) $names[] = $row->name;
        $names = array_values(array_unique($names)); natcasesort($names); return array_values($names);
    }
    public function entitled($asset, $profile) {
        if ((int)$asset->owner_profile_id === (int)$profile) return true;
        $right = Data::right($asset->id, $profile);
        if (!$right) return false;
        if (!(int)$right->transaction_id) return true;
        return in_array((int)$right->transaction_id, \DavvagCredits::ActiveTransactions('asset-library', $profile, [(int)$right->transaction_id], $this->ledger), true);
    }
    public function safe($asset, $profile, $config = null) {
        $config ??= Settings::read();
        $owned = (int)$asset->owner_profile_id === $profile;
        $entitled = $this->entitled($asset, $profile);
        return ['id'=>$asset->id, 'title'=>$asset->title, 'description'=>$asset->description, 'catogory'=>$asset->catogory,
            'tags'=>json_decode($asset->tags_json, true) ?: [], 'priceCredits'=>(int)$asset->price_credits,
            'format'=>strtoupper($asset->extension), 'mimeType'=>$asset->mime_type, 'width'=>(int)$asset->width_px,
            'height'=>(int)$asset->height_px, 'bytes'=>(int)$asset->byte_size, 'creator'=>$asset->creator_name,
            'owner'=>$owned, 'acquired'=>$entitled, 'status'=>$asset->status, 'license'=>$asset->license_code,
            'revision'=>(int)$asset->revision, 'createdAt'=>$asset->created_at,
            'previewUrl'=>Storage::previewUrl($asset->storage_profile, $asset->preview_key) ?: 'components/asset-library/api/service/Preview?id='.$asset->id,
            'quote'=>hash('sha256', implode('|', [$asset->id,$asset->revision,$asset->price_credits,$config['version'],$config['commissionBps']])),
            'sellerCredits'=>(int)$asset->price_credits-intdiv((int)$asset->price_credits*(int)$config['commissionBps'],10000)];
    }
    public function listing($profile, $input) {
        $profile = Rules::profile($profile); $scope = $input['scope'] ?? 'browse';
        if (!in_array($scope, ['browse','mine','acquired'], true)) throw new Fault('Choose a library collection.');
        $conditions = [];
        if ($scope === 'mine') $conditions[] = Data::where('owner_profile_id', $profile);
        elseif ($scope === 'acquired') {
            $rights = Data::rows(Data::RIGHTS, [Data::where('buyer_profile_id',$profile)], 10000);
            $ids = array_values(array_unique(array_map(fn($right)=>$right->asset_id,$rights)));
            if (!$ids) return ['items'=>[], 'hasMore'=>false];
            $conditions[] = Data::where('id', $ids, 'IN');
            $conditions[] = Data::where('status', 'blocked', '<>');
        } else $conditions[] = Data::where('status', 'published');
        $search = Rules::text($input['search'] ?? '', 'search', 160, false);
        if ($search !== '') $conditions[] = Data::where('search_text', '%'.mb_strtolower(str_replace(['%','_'], ['\\%','\\_'], $search)).'%', 'LIKE');
        if (!empty($input['catogory'])) $conditions[] = Data::where('catogory', Rules::text($input['catogory'], 'category', 80));
        $format = $input['format'] ?? '';
        if ($format !== '') { if (!in_array($format, ['svg','png','jpg','webp'], true)) throw new Fault('Invalid image format.'); $conditions[] = Data::where('extension', $format); }
        if (($input['pricing'] ?? '') === 'free') $conditions[] = Data::where('price_credits',0);
        elseif (($input['pricing'] ?? '') === 'paid') $conditions[] = Data::where('price_credits',0,'>');
        $offset = Rules::integer($input['offset'] ?? 0, 0, 10000000, 'page');
        $limit = 24; $rows = Data::rows(Data::ASSETS, $conditions, $limit+1, $offset, [['column'=>'created_at','direction'=>'DESC'],['column'=>'id','direction'=>'DESC']]);
        $more = count($rows)>$limit; $config = Settings::read();
        return ['items'=>array_map(fn($row)=>$this->safe($row,$profile,$config),array_slice($rows,0,$limit)), 'hasMore'=>$more];
    }
    public function publish($profile, $creator, $bytes, $preview, $input) {
        $profile = Rules::profile($profile);
        if (($input['attested'] ?? false) !== true) throw new Fault('Confirm that you own or have permission to distribute this asset.');
        $metadata = Rules::metadata($input);
        $license = $input['license'] ?? 'standard';
        if (!in_array($license, ['standard','cc0','cc-by-4.0'], true)) throw new Fault('Choose an asset license.');
        $key = Rules::text($input['uploadKey'] ?? '', 'upload operation', 80);
        if (!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$key)) throw new Fault('Invalid upload operation.');
        if (strlen($bytes)>Rules::MAX_BYTES) throw new Fault('Assets are limited to 20 MB.');
        $svg = preg_match('/^\s*(?:<\?xml[^>]*>\s*)?<svg\b/i', $bytes) || str_contains(substr($bytes,0,1000), '<!DOCTYPE');
        if ($svg) { $inspection = Svg::inspect($bytes); $bytes = $inspection['bytes']; unset($inspection['bytes']); }
        else $inspection = Rules::raster($bytes);
        $previewBytes = Rules::preview($preview);
        $id = substr(hash('sha256',$profile.'|'.$key),0,32);
        $hash = hash('sha256',$bytes); $previewHash = hash('sha256',$previewBytes);
        $fingerprint = hash('sha256',json_encode([$metadata,$license,$hash,$previewHash],JSON_THROW_ON_ERROR));
        $existing = Data::asset($id);
        if ($existing) { if (!hash_equals($existing->upload_fingerprint,$fingerprint)) throw new Fault('This upload operation was already used for different content.',409); return $this->safe($existing,$profile); }
        $config = Settings::read(); $storage = $config['active'];
        $originalKey = 'originals/'.$id.'/'.$hash.'.'.$inspection['extension'];
        $previewKey = 'previews/'.$id.'/'.$previewHash.'.png';
        Storage::put($storage,$originalKey,$bytes,$inspection['mime_type']);
        Storage::put($storage,$previewKey,$previewBytes,'image/png');
        $values = array_merge($metadata,$inspection,['id'=>$id,'owner_profile_id'=>$profile,
            'creator_name'=>Rules::text($creator,'creator name',160), 'byte_size'=>strlen($bytes),'sha256'=>$hash,
            'storage_profile'=>$storage,'object_key'=>$originalKey,'preview_key'=>$previewKey,
            'license_code'=>$license,'status'=>'published','revision'=>1,'access_nonce'=>'',
            'upload_fingerprint'=>$fingerprint,'created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')]);
        try { $asset = Data::insert(Data::ASSETS,$values); }
        catch (Fault $error) {
            $asset = Data::asset($id);
            if (!$asset || !hash_equals($asset->upload_fingerprint,$fingerprint)) throw $error;
        }
        Data::category($metadata['catogory']);
        return $this->safe($asset,$profile);
    }
    public function acquire($profile, $input) {
        $profile = Rules::profile($profile); $asset = Data::asset(Rules::id($input['id'] ?? ''));
        if (!$asset || $asset->status === 'blocked') throw new Fault('This asset is unavailable.',404);
        if ($this->entitled($asset,$profile)) return ['asset'=>$this->safe($asset,$profile), 'alreadyAcquired'=>true];
        if ($asset->status !== 'published') throw new Fault('This asset is no longer listed.',409);
        // A refunded historic receipt must never silently reactivate through an idempotent replay.
        if (Data::right($asset->id,$profile)) throw new Fault('This acquisition was reversed. Contact an administrator.',409);
        $config = Settings::read(); $safe = $this->safe($asset,$profile,$config);
        if (!is_string($input['quote'] ?? null) || !hash_equals($safe['quote'],$input['quote'])) throw new Fault('The price or seller terms changed. Refresh and review them before continuing.',409);
        $key = Rules::entitlementKey($asset->id,$profile);
        $commission = intdiv((int)$asset->price_credits*(int)$config['commissionBps'],10000);
        $receipt = ['entitlement_key'=>$key,'asset_id'=>$asset->id,'buyer_profile_id'=>$profile,
            'seller_profile_id'=>(int)$asset->owner_profile_id,'price_credits'=>(int)$asset->price_credits,
            'commission_credits'=>$commission,'seller_credits'=>(int)$asset->price_credits-$commission,
            'transaction_id'=>0,'license_code'=>$asset->license_code,'created_at'=>gmdate('Y-m-d H:i:s')];
        try {
            if (!(int)$asset->price_credits) {
                Data::scope(function() use($asset,$receipt) {
                    \SOSSData::Transaction([Data::ASSETS,Data::RIGHTS],function() use($asset,$receipt) {
                        $locked = \SOSSData::UpdateIf(Data::ASSETS,(object)['id'=>$asset->id,'access_nonce'=>bin2hex(random_bytes(16))],
                            ['revision'=>(int)$asset->revision,'status'=>'published','price_credits'=>0]);
                        if (!$locked || !$locked->success || ($locked->affectedRows ?? 0)!==1) throw new Fault('Asset terms changed. Refresh and retry.',409);
                        Data::insert(Data::RIGHTS,$receipt);
                    });
                });
            } else {
                \DavvagCredits::Purchase('asset-library',$profile,(int)$asset->owner_profile_id,(int)$asset->price_credits,$asset->id,
                    ['referenceType'=>'asset','idempotencyKey'=>'asset-acquire:'.$key,'description'=>'Asset: '.$asset->title,
                     'commissionBps'=>(int)$config['commissionBps'],'metadata'=>['assetId'=>$asset->id,'assetRevision'=>(int)$asset->revision]],
                    function($db,$tx) use($asset,$receipt) {
                        $locked = $db->one('SELECT * FROM asset_library_asset WHERE id=? FOR UPDATE','s',[$asset->id]);
                        if (!$locked || $locked->status!=='published' || (int)$locked->revision!==(int)$asset->revision || (int)$locked->price_credits!==(int)$asset->price_credits) throw new Fault('Asset terms changed. No credits were charged.',409);
                        $receipt['transaction_id'] = (int)$tx->id;
                        $db->insert(Data::RIGHTS,$receipt);
                    },$this->ledger);
            }
        } catch (\Throwable $error) { if (!$this->entitled($asset,$profile)) throw $error; }
        return ['asset'=>$this->safe($asset,$profile), 'alreadyAcquired'=>false];
    }
    public function change($profile, $admin, $input) {
        $asset = Data::asset(Rules::id($input['id'] ?? ''));
        if (!$asset || (!$admin && (int)$asset->owner_profile_id!==$profile)) throw new Fault('You cannot change this asset.',403);
        if ((int)($input['revision'] ?? 0)!==(int)$asset->revision) throw new Fault('This asset changed. Reload before saving.',409);
        $action = $input['action'] ?? 'metadata'; $changes = ['updated_at'=>gmdate('Y-m-d H:i:s')];
        if ($asset->status==='blocked' && !$admin) throw new Fault('This asset was blocked by an administrator.',403);
        if ($action==='metadata') { $changes = array_merge($changes,Rules::metadata($input)); Data::category($changes['catogory']); }
        elseif ($action==='withdraw') $changes['status']='withdrawn';
        elseif ($action==='publish') $changes['status']='published';
        elseif ($action==='block' && $admin) $changes['status']='blocked';
        else throw new Fault('Invalid asset action.');
        return $this->safe(Data::update($asset,$changes),$profile);
    }
    public function read($profile, $id, $preview = false, $admin = false) {
        $profile = Rules::profile($profile); $asset = Data::asset(Rules::id($id));
        if (!$asset || ($asset->status==='blocked' && !$admin)) throw new Fault('The asset is unavailable.',404);
        $entitled = $this->entitled($asset,$profile);
        if ($preview) { if ($asset->status!=='published' && !$entitled && !$admin) throw new Fault('The asset is unavailable.',404); }
        elseif (!$entitled) throw new Fault('Acquire this asset before downloading it.',403);
        $bytes = Storage::get($asset->storage_profile,$preview ? $asset->preview_key : $asset->object_key);
        if (!$preview && !hash_equals($asset->sha256,hash('sha256',$bytes))) throw new Fault('The stored asset failed its integrity check.',503);
        return ['asset'=>$asset,'bytes'=>$bytes,'mime'=>$preview?'image/png':$asset->mime_type];
    }
}
