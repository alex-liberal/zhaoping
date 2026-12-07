<?php
namespace app\common\library\xilujob;

use app\common\model\xilujob\JobCategory;
use think\Db;

final class PcResumeEditor
{
    public const EXTRA_SECTIONS = [
        'projects' => '项目经历', 'training' => '培训经历',
        'languages' => '语言能力', 'leadership' => '学生干部经历',
    ];

    private const MODULE_TABLES = [
        'job_intention' => 'xilujob_resume_job_intention',
        'work' => 'xilujob_resume_work', 'education' => 'xilujob_resume_education',
    ];

    public static function details(int $resumeId): array
    {
        $details = self::storedDetails($resumeId);
        unset($details['private_street']);
        return $details;
    }

    /** 详细地址仅在本人编辑与培训意愿中读取，公开简历不返回。 */
    public static function ownerStreet(int $resumeId): string
    {
        return self::storedDetails($resumeId)['private_street'] ?? '';
    }

    private static function storedDetails(int $resumeId): array
    {
        $json = Db::name('xilujob_pc_resume_details')->where('resume_id', $resumeId)->value('details');
        return json_decode((string) $json, true) ?: [];
    }

    /** 调用方在事务中先锁定简历，再锁基本信息，与 PC 编辑采用相同顺序。 */
    public static function saveResidence(int $resumeId, array $changes): void
    {
        if (!$changes) return;
        $details = self::storedDetails($resumeId);
        if (array_key_exists('address', $changes)) $details['private_street'] = $changes['address'];
        if (array_key_exists('city', $changes)) {
            // 旧简历可能还没有 identity。保留它的缺省状态，让其他字段继续从 PC 资料回填。
            if (isset($details['identity'])) $details['identity']['city'] = $changes['city'];
            else $details['residence_city'] = $changes['city'];
        }
        self::writeDetails($resumeId, $details);
    }

    private static function writeDetails(int $resumeId, array $details): void
    {
        $payload = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        Db::name('xilujob_pc_resume_details')->insert(['resume_id' => $resumeId, 'details' => $payload], true);
    }

    public static function options(): array
    {
        return [
            'jobs' => self::jobOptions(),
            'cities' => Db::name('xilujob_area')->where('level', 2)->field('id,name,pid')->order('id')->select(),
            'industries' => Db::name('xilujob_industry_category')->whereNull('deletetime')->field('id,name')->order('weigh desc,id')->select(),
            'salaries' => Db::name('xilujob_salary')->where('option_type', 3)->field('id,name,min,max')->order('min,max,id')->select(),
            'education' => Db::name('xilujob_education_level')->field('id,name')->order('id')->select(),
            'states' => Db::name('xilujob_work_state')->field('id,name')->order('weigh desc,id')->select(),
            'political' => PcResumeIdentity::POLITICAL,
        ];
    }

    private static function jobOptions(): array
    {
        // 简历读取后台职位分类的当前名称，行政人员改名后无需等待缓存失效。
        $rows = collection(JobCategory::field('id,pid,category_name,path')->order('weigh desc,id asc')->select())->toArray();
        $byId = array_column($rows, null, 'id');
        $jobs = [];
        foreach ($rows as $row) {
            $path = explode(',', trim($row['path'], ','));
            if (count($path) < 3 || !isset($byId[$path[0]], $byId[$row['pid']])) continue;
            $jobs[] = [
                'id' => $row['id'],
                'name' => $row['category_name'],
                'category_id' => $path[0],
                'category' => $byId[$path[0]]['category_name'],
                'group_id' => $row['pid'],
                'group' => $byId[$row['pid']]['category_name'],
            ];
        }
        return $jobs;
    }

    public static function change(int $userId, int $resumeId, string $section, string $id, string $operation, array $input): array
    {
        if (!in_array($operation, ['save', 'remove'], true)) throw new \InvalidArgumentException('无效的简历操作');
        foreach ($input as $value) {
            if (!is_string($value) && !is_int($value)) throw new \InvalidArgumentException('简历字段格式无效');
        }
        return Db::transaction(function () use ($userId, $resumeId, $section, $id, $operation, $input) {
            $resume = Db::name('xilujob_resume')->where(['id' => $resumeId, 'user_id' => $userId])
                ->whereNull('deletetime')->lock(true)->find();
            if (!$resume) throw new \InvalidArgumentException('该简历不存在');

            if ($section === 'status') {
                if ($operation !== 'save') throw new \InvalidArgumentException('请选择求职状态');
                $statusId = self::dictionary('xilujob_work_state', $input['current_state_id'] ?? '', '求职状态');
                Db::name('xilujob_resume_personal_info')->where(['resume_id' => $resumeId, 'user_id' => $userId])
                    ->whereNull('deletetime')->update(['current_state_id' => $statusId, 'updatetime' => time()]);
                ResumeLibrary::getResumeLibrary($resumeId)->updateResumeCompleteProgress();
                return self::details($resumeId);
            }
            if ($section === 'summary') {
                $summary = Db::name('xilujob_resume_summary')->where(['resume_id' => $resumeId, 'user_id' => $userId])
                    ->whereNull('deletetime')->find();
                if (!$summary) throw new \InvalidArgumentException('未找到个人优势');
                $library = ResumeLibrary::getResumeLibrary($resumeId);
                if ($operation === 'remove') {
                    Db::name('xilujob_resume_summary')->where('id', $summary['id'])
                        ->update(['content' => '', 'updatetime' => time()]);
                    $library->updateResumeCompleteProgress();
                } else {
                    $library->edit(ResumeLibrary::MODULE_SUMMARY, [
                        'id' => $summary['id'], 'content' => self::text($input, 'content', 300, '个人优势'),
                    ]);
                }
                return self::details($resumeId);
            }

            $details = self::storedDetails($resumeId);
            if ($section === 'identity' && $operation === 'save') {
                $details['identity'] = self::saveIdentity($userId, $resumeId, $input);
            } elseif (isset(self::MODULE_TABLES[$section])) {
                self::changeModule($resumeId, $section, $id, $operation, $input, $details);
            } elseif (isset(self::EXTRA_SECTIONS[$section])) {
                self::changeExtra($section, $id, $operation, $input, $details);
            } else {
                throw new \InvalidArgumentException('该栏目暂不支持编辑');
            }
            // 锁定简历主记录后合并扩展字段，避免多标签页编辑不同栏目时相互覆盖。
            self::writeDetails($resumeId, $details);
            unset($details['private_street']);
            return $details;
        });
    }

    private static function saveIdentity(int $userId, int $resumeId, array $input): array
    {
        $personal = Db::name('xilujob_resume_personal_info')->where(['resume_id' => $resumeId, 'user_id' => $userId])
            ->whereNull('deletetime')->lock(true)->find();
        if (!$personal) throw new \InvalidArgumentException('未找到简历个人信息');

        $birth = self::month($input, 'birth_month', '出生年月');
        $work = self::month($input, 'work_since', '参加工作时间');
        if ($birth !== '' && $work !== '' && $work <= $birth) {
            throw new \InvalidArgumentException('参加工作时间应晚于出生年月');
        }
        $identity = self::text($input, 'occupation', 7, '当前身份', false);
        if (!in_array($identity, ['', 'worker', 'student'], true)) {
            throw new \InvalidArgumentException('请选择有效的当前身份');
        }
        $political = self::text($input, 'political', 20, '政治面貌', false);
        if ($political !== '' && !in_array($political, PcResumeIdentity::POLITICAL, true)) {
            throw new \InvalidArgumentException('请选择有效的政治面貌');
        }

        // 保留以前录入的具体日期，月份改变时只存用户选择的精度。
        $data = [
            'realname' => self::text($input, 'realname', 20, '姓名'),
            'gender' => self::number($input['gender'] ?? '', '性别', 2),
            'birthdate' => substr($personal['birthdate'], 0, 7) === $birth ? $personal['birthdate'] : $birth,
            'hukou_city' => self::text($input, 'hukou_city', 50, '户口所在地', false),
        ];
        if (array_key_exists('mobile', $input)) {
            $data['mobile'] = self::text($input, 'mobile', 11, '简历联系电话');
            if (!MemberPhone::number($data['mobile'])) throw new \InvalidArgumentException('请填写有效的中国大陆手机号');
        }
        if (array_key_exists('email', $input)) {
            $data['email'] = self::text($input, 'email', 50, '简历邮箱');
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) throw new \InvalidArgumentException('请填写有效的电子邮箱');
        }
        Db::name('xilujob_resume_personal_info')->where('id', $personal['id'])->update($data + ['updatetime' => time()]);
        ResumeLibrary::getResumeLibrary($resumeId)->updateResumeCompleteProgress();

        return [
            'occupation' => $identity, 'work_since' => $work, 'political' => $political,
            'city' => self::text($input, 'city', 50, '现居住城市', false),
            'overseas' => ($input['overseas'] ?? '') === '1',
        ];
    }

    private static function month(array $input, string $key, string $label): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        if ($value !== '' && (!preg_match('/^(?:19|20)\d{2}-(?:0[1-9]|1[0-2])$/D', $value) || $value > date('Y-m'))) {
            throw new \InvalidArgumentException('请填写有效的' . $label);
        }
        return $value;
    }

    private static function changeModule(int $resumeId, string $section, string $id, string $operation, array $input, array &$details): void
    {
        $recordId = $id === '' ? 0 : self::number($id, '简历记录');
        $library = ResumeLibrary::getResumeLibrary($resumeId);
        if ($operation === 'remove') {
            if (!$recordId) throw new \InvalidArgumentException('该简历记录不存在');
            $library->del($section, $recordId);
            unset($details[$section][$recordId]);
            return;
        }
        if (!$recordId && Db::name(self::MODULE_TABLES[$section])->where('resume_id', $resumeId)->whereNull('deletetime')->count() >= 30) {
            throw new \InvalidArgumentException('每个栏目最多保存 30 项');
        }

        if ($section === 'job_intention') {
            [$data, $extra] = self::intention($input);
        } elseif ($section === 'work') {
            $data = self::dates($input) + [
                'company_name' => self::text($input, 'company_name', 50, '公司名称'),
                'job_title' => self::text($input, 'job_title', 20, '职位名称'),
                'detail' => self::text($input, 'detail', 500, '工作描述'),
            ];
            $extra = [
                'industry' => self::optionalDictionary('xilujob_industry_category', $input['industry'] ?? '', '所属行业'),
                'monthly_salary' => self::optionalMoney($input['monthly_salary'] ?? '', '月薪'),
                'internship' => ($input['internship'] ?? '') === '1',
            ];
        } else {
            $data = self::dates($input) + [
                'school_name' => self::text($input, 'school_name', 20, '学校名称'),
                'major' => self::text($input, 'major', 20, '专业'),
                'education_level_id' => self::dictionary('xilujob_education_level', $input['education_level_id'] ?? '', '学历'),
            ];
            $extra = ['overseas' => ($input['overseas'] ?? '') === '1'];
        }

        $record = $recordId ? $library->edit($section, $data + ['id' => $recordId]) : $library->add($section, $data);
        $details[$section][(int) $record->id] = $extra;
    }

    private static function intention(array $input): array
    {
        $kind = self::number($input['job_type'] ?? '', '工作性质', 2);
        $category = self::dictionary('xilujob_job_category', $input['fav_category_id'] ?? '', '期望职位');
        $city = self::number($input['fav_city_id'] ?? '', '期望城市');
        if (!Db::name('xilujob_area')->where(['id' => $city, 'level' => 2])->count()) {
            throw new \InvalidArgumentException('请选择期望城市');
        }
        $industryIds = array_filter(explode(',', (string) ($input['industries'] ?? '')), 'strlen');
        $industryIds = array_values(array_unique($industryIds));
        if (count($industryIds) > 3) throw new \InvalidArgumentException('最多选择 3 个行业');
        $industries = array_map(function ($id) {
            return self::dictionary('xilujob_industry_category', $id, '期望行业');
        }, $industryIds);
        $min = self::optionalMoney($input['salary_min'] ?? '', '最低薪资');
        $max = self::optionalMoney($input['salary_max'] ?? '', '最高薪资');
        if (($min === null) !== ($max === null) || ($min !== null && $max < $min)) {
            throw new \InvalidArgumentException('请填写有效的薪资区间');
        }

        // PC 保留原始区间，已有推荐和小程序仍读取最接近的月薪档位。
        $salaryId = 0;
        if ($min !== null) {
            $best = PHP_INT_MAX;
            foreach (Db::name('xilujob_salary')->where('option_type', 3)->field('id,min,max')->select() as $salary) {
                $distance = abs($min - $salary['min']) + abs($max - $salary['max']);
                if ($distance < $best) {
                    $best = $distance;
                    $salaryId = (int) $salary['id'];
                }
            }
        }
        return [[
            'job_type' => $kind, 'fav_category_id' => $category, 'fav_city_id' => $city,
            'expect_salary_id' => $salaryId, 'industry_category_id' => $industries[0] ?? 0,
        ], ['industries' => $industries, 'salary_min' => $min, 'salary_max' => $max]];
    }

    private static function changeExtra(string $section, string $id, string $operation, array $input, array &$details): void
    {
        $rows = $details[$section] ?? [];
        if ($id !== '' && !isset($rows[$id])) throw new \InvalidArgumentException('该记录已不存在，请刷新页面');
        if ($operation === 'remove') {
            if ($id === '') throw new \InvalidArgumentException('该记录不存在');
            unset($rows[$id]);
        } else {
            if ($id === '' && count($rows) >= 30) throw new \InvalidArgumentException('每个栏目最多保存 30 项');
            $id = $id ?: bin2hex(random_bytes(8));
            $rows[$id] = [
                'title' => self::text($input, 'title', 60, '名称'),
                'subtitle' => self::text($input, 'subtitle', 60, '补充信息', false),
                'detail' => self::text($input, 'detail', 500, '说明', false),
            ] + ($section === 'languages' ? [] : self::dates($input));
        }
        $details[$section] = $rows;
    }

    private static function text(array $input, string $key, int $limit, string $label, bool $required = true): string
    {
        $value = trim((string) ($input[$key] ?? ''));
        if (($required && $value === '') || mb_strlen($value) > $limit) {
            throw new \InvalidArgumentException('请填写' . $label . '，长度不得超过 ' . $limit . ' 字');
        }
        return $value;
    }

    private static function dates(array $input): array
    {
        $start = trim((string) ($input['start'] ?? ''));
        $end = ($input['ongoing'] ?? '') === '1' ? '至今' : trim((string) ($input['end'] ?? ''));
        $month = '/^(?:19|20)[0-9]{2}-(?:0[1-9]|1[0-2])$/D';
        if (!preg_match($month, $start) || ($end !== '至今' && (!preg_match($month, $end) || $end <= $start))) {
            throw new \InvalidArgumentException('请填写有效的起止年月，结束时间应晚于开始时间');
        }
        return compact('start', 'end');
    }

    private static function number($input, string $label, int $max = 2147483647): int
    {
        $value = filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($value === false) throw new \InvalidArgumentException('请填写有效的' . $label);
        return $value;
    }

    private static function optionalMoney($input, string $label): ?int
    {
        return $input === '' || $input === null ? null : self::number($input, $label, 10000000);
    }

    private static function optionalDictionary(string $table, $input, string $label): int
    {
        return $input === '' || $input === '0' ? 0 : self::dictionary($table, $input, $label);
    }

    private static function dictionary(string $table, $input, string $label): int
    {
        $id = self::number($input, $label);
        $query = Db::name($table)->where('id', $id);
        if ($table === 'xilujob_industry_category') $query->whereNull('deletetime');
        if (!$query->count()) throw new \InvalidArgumentException('请选择' . $label);
        return $id;
    }
}
