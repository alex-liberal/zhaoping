<?php

namespace app\common\model\xilujob;

use think\Db;
use think\Model;
use traits\model\SoftDelete;

class Banner extends Model
{

    use SoftDelete;



    // 表名
    protected $name = 'xilujob_banner';

    protected $deleteTime = 'deletetime';
    // 追加属性
    protected $append = [
        'status_text'
    ];


    public function getStatusList()
    {
        return ['0' => __('Status 0'), '1' => __('Status 1')];
    }

    public function getStatusTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['status']) ? $data['status'] : '');
        $list = $this->getStatusList();
        return isset($list[$value]) ? $list[$value] : '';
    }

    /**
     * 获取状态正常的banner
     * @param $group
     * @param $cityId
     * @param boolean $minapp true 取小程序的
     * @return false|\PDOStatement|string|\think\Collection
     */
    public static function getBanners($group,$cityId,$minapp) {
        if (in_array($group, ['pc_index', 'pc_job_fair'], true)) {
            return [];
        }
        static::where('group', $group)->where('status',1)->update(['show_count'=>Db::raw('show_count+1')]);
        $isExam = $minapp && $group === 'exam_index';
        $fields = $isExam ? 'id,minapp_url,image,video_cover' : 'id,url,minapp_url,image';
        $query = static::where('group', $group)->where('status',1)->order('weigh')->field($fields);
        if ($isExam) $query->limit(8);
        if($minapp) {
            // 首页支持纯展示图片，跳转链接可以留空。
            $query->where(($group === 'index' || $isExam) ? 'image' : 'minapp_url', '<>', '');
        }else {
            $query->where('url','<>', '');
        }
        $query->where(function ($query) use($cityId){
            $query->whereOr('city_id', $cityId)->whereOr('city_id',0);
        });
        return $query->select();
    }

    /**
     * 随机获得一个banner
     * @param $group
     * @param $cityId
     * @param $minapp
     */
    public static function getBannerRandom($group, $cityId,$minapp) {
        $banners = self::getBanners($group, $cityId, $minapp);
        return $banners ? $banners[array_rand($banners)] : null;
    }
}
