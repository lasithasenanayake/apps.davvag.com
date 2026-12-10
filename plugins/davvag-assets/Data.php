<?php
namespace davvag_assets;

final class Data {
    const ASSETS = 'asset_library_asset';
    const RIGHTS = 'asset_library_entitlement';
    const CATEGORIES = 'asset_library_category';
    public static function scope($callback) {
        return \SOSSData::WithServiceNamespaces([self::ASSETS, self::RIGHTS, self::CATEGORIES], $callback);
    }
    public static function ensure() {
        self::scope(function() {
            foreach ([self::ASSETS, self::RIGHTS, self::CATEGORIES] as $namespace) self::rows($namespace, [], 1);
        });
    }
    public static function rows($namespace, $conditions = [], $limit = 40, $offset = 0, $sorting = []) {
        return self::scope(function() use ($namespace, $conditions, $limit, $offset, $sorting) {
            $query = ['conditions'=>$conditions, 'pageSize'=>$limit, 'pageFrom'=>$offset];
            if ($sorting) $query['sorting'] = $sorting;
            $reply = \SOSSData::Query($namespace, $query, null, 'DESC', $limit, $offset, null, false);
            if (!$reply || !$reply->success) throw new Fault('Asset records could not be loaded.', 503);
            return $reply->result ?: [];
        });
    }
    public static function where($field, $value, $operator = '=') { return ['column'=>$field, 'operator'=>$operator, 'value'=>$value]; }
    public static function one($namespace, $conditions) { return self::rows($namespace, $conditions, 1)[0] ?? null; }
    public static function asset($id) { return self::one(self::ASSETS, [self::where('id', Rules::id($id))]); }
    public static function right($asset, $profile) { return self::one(self::RIGHTS, [self::where('entitlement_key', Rules::entitlementKey($asset, $profile))]); }
    public static function insert($namespace, $values) {
        return self::scope(function() use ($namespace, $values) {
            $reply = \SOSSData::Insert($namespace, (object)$values);
            if (!$reply || !$reply->success) throw new Fault('The asset record could not be saved. Retry using the same operation.', 503);
            return (object)$values;
        });
    }
    public static function update($record, $changes) {
        return self::scope(function() use ($record, $changes) {
            $values = (object)array_merge(['id'=>$record->id, 'revision'=>(int)$record->revision+1], $changes);
            $reply = \SOSSData::UpdateIf(self::ASSETS, $values, ['revision'=>(int)$record->revision]);
            if (!$reply || !$reply->success) throw new Fault('The asset could not be updated.', 503);
            if (($reply->affectedRows ?? 0) !== 1) throw new Fault('This asset changed. Reload before saving.', 409);
            return self::asset($record->id);
        });
    }
    public static function category($name) {
        $id = substr(hash('sha256', mb_strtolower($name)), 0, 32);
        if (self::one(self::CATEGORIES, [self::where('id', $id)])) return;
        try { self::insert(self::CATEGORIES, ['id'=>$id, 'name'=>$name]); }
        catch (Fault $error) { if (!self::one(self::CATEGORIES, [self::where('id', $id)])) throw $error; }
    }
}
