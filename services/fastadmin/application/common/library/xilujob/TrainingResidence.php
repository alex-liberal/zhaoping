<?php
namespace app\common\library\xilujob;

use think\Db;

/** 培训与简历共用地区字典。仅能唯一定位到区县的旧住址才可直接回填。 */
final class TrainingResidence
{
    private static function districts()
    {
        return Db::name('xilujob_area')->alias('d')
            ->join('__XILUJOB_AREA__ c', 'c.id=d.pid AND c.level=2')
            ->join('__XILUJOB_AREA__ p', 'p.id=c.pid AND p.level=1')
            ->where('d.level', 3)
            ->field('p.id province_id,c.id city_id,d.id district_id,p.name province,c.name city,d.name district');
    }

    public static function fromId(int $id): array
    {
        $row = $id > 0 ? self::districts()->where('d.id', $id)->find() : null;
        if (!$row) throw new \InvalidArgumentException('请选择有效的所在区县');
        return $row;
    }

    public static function label(array $row): string
    {
        return implode(' / ', array_unique([$row['province'], $row['city'], $row['district']]));
    }

    public static function fromLabel(string $label): array
    {
        $label = preg_replace('/[\s\/／,，·]+/u', '', $label);
        if ($label === '') return [];
        $rows = self::districts()->whereRaw('RIGHT(?, CHAR_LENGTH(d.name)) = d.name', [$label])->select();
        $matches = [];
        foreach ($rows as $row) {
            $p = $row['province']; $c = $row['city']; $d = $row['district'];
            $labels = [$p.$c.$d, $c.$d, $d];
            if ($c === $p || in_array($c, ['市辖区','县'], true)) $labels[] = $p.$d;
            if (in_array($label, $labels, true)) $matches[] = $row;
        }
        return count($matches) === 1 ? $matches[0] : [];
    }
}
