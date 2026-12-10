<?php

namespace app\api\controller;

use addons\recruitexam\library\NoticeMarkup;
use app\common\controller\Api;
use app\common\library\xilujob\NewsDocuments;
use app\common\library\xilujob\SinglePageContent;
use app\common\library\xilujob\PositionCatalog;
use app\common\library\xilujob\PcBannerLink;
use think\Db;
use app\common\model\xilujob\FeaturedCompany;

class Portal extends Api
{
    private const PUBLIC_ARTICLE_CATEGORIES = ['服务中心', '园区头条', '媒体聚焦'];

    private const RESOURCE_CATEGORIES = ['资料管理', '资料下载'];

    protected $noNeedLogin = ['services', 'article', 'resources', 'resource', 'homepage', 'companies', 'company', 'site_info', 'pc_banners', 'featured_companies', 'featured_company'];
    protected $noNeedRight = ['services', 'article', 'resources', 'resource', 'homepage', 'companies', 'company', 'site_info', 'pc_banners', 'featured_companies', 'featured_company'];

    public function featured_companies()
    {
        $this->requireGet();
        $this->success('', FeaturedCompany::published()->order('f.weigh desc,f.id desc')->limit(50)->select());
    }

    public function featured_company()
    {
        $this->requireGet();
        $id = $this->request->get('id/d', 0);
        $company = FeaturedCompany::published()->where('f.id', $id)->find();
        if (!$company) {
            $this->error('企业信息暂不可查看');
        }
        $company['details'] = Db::name('xilujob_featured_company')->where('id', $id)->value('details');
        $jobs = FeaturedCompany::jobs($id);
        $jobId = $this->request->get('job_id/d', 0);
        if ($jobId) {
            $job = $jobs->where('j.id', $jobId)
                ->join('__XILUJOB_JOB_INFO__ info', 'info.job_id=j.id', 'LEFT')
                ->field('j.id,j.job_name,j.salary_type,j.salary_min,j.salary_max,info.responsibility,info.requirement')
                ->find();
            if (!$job) $this->error('职位已下架或暂不可查看');
            $this->success('', ['company' => $company, 'job' => $job]);
        }
        $company['jobs'] = $jobs->field('j.id,j.job_name,j.salary_type,j.salary_min,j.salary_max')
            ->order('j.publish_time desc,j.id desc')->limit(100)->select();
        $this->success('', $company);
    }

    public function pc_banners()
    {
        $this->requireGet();
        $group = $this->request->get('placement/s', 'home') === 'jobFair' ? 'pc_job_fair' : 'pc_index';
        $rows = Db::name('xilujob_banner')->where('group', $group)->where('status', 1)
            ->whereNull('deletetime')->field('id,image,url,video_cover')->order('weigh asc,id asc')->select();
        $banners = [];
        foreach ($rows as $row) {
            $path = (string) $row['image'];
            if (preg_match('#^/uploads/[a-zA-Z0-9/_-]+\.(jpe?g|png|webp|gif|bmp|mp4|webm)$#iD', $path, $match)) {
                $banners[] = [
                    'id' => $row['id'],
                    'media' => $path,
                    'poster' => preg_match('#^/uploads/[a-zA-Z0-9/_-]+\.(?:jpe?g|png|webp|gif|bmp)$#iD', (string) $row['video_cover'])
                        ? $row['video_cover'] : '',
                    'url' => PcBannerLink::normalize($row['url']) ?? '',
                    'video' => in_array(strtolower($match[1]), ['mp4', 'webm'], true),
                ];
            }
        }
        $this->success('', $banners);
    }

    public function site_info()
    {
        $this->requireGet();
        $this->success('', [
            'name' => trim((string) config('site.name')),
            'banner' => \app\common\library\SiteBranding::logo('banner', ''),
            'logo' => \app\common\library\SiteBranding::logo('logo', '/assets/img/admin-zhida-icon.png'),
            'favicon' => \app\common\library\SiteBranding::iconUrl(),
            // 已缓存的 PC 客户端仍会读取 seo_title，两处统一返回站点名称。
            'seo_title' => trim((string) config('site.name')),
            'seo_keywords' => trim((string) config('site.seo_keywords')),
            'seo_description' => trim((string) config('site.seo_description')),
        ]);
    }

    public function homepage()
    {
        $this->requireGet();
        $publishedJobs = Db::name('xilujob_job')->alias('j')
            ->join('__XILUJOB_COMPANY_PROFILE__ p', 'p.id = j.publisher_id AND j.publisher_type = 2', 'LEFT')
            ->join('__XILUJOB_ENTERPRISE_INFO__ e', 'e.company_id = p.id AND e.deletetime IS NULL', 'LEFT')
            ->join('__XILUJOB_AREA__ city', 'city.id = j.city_id', 'LEFT')
            ->join('__XILUJOB_JOB_CATEGORY__ category', 'category.id = j.job_category_id', 'LEFT')
            ->where('j.status', 1)->where('j.black', 0)->whereNull('j.deletetime')
            ->where(function ($query) {
                $query->whereNull('p.id')->whereOr(function ($approved) {
                    $approved->where('p.audit_status', 1)->whereNull('p.deletetime');
                });
            })
            ->field('j.id,j.job_name,j.salary_type,j.salary_min,j.salary_max,category.category_name,city.name AS address,p.id AS company_id,e.company_name,e.full_name,e.logo');
        $hot = (clone $publishedJobs)->order('j.in_hurry desc,j.apply_count desc,j.id desc')->limit(10)->select();
        $token = \think\Cookie::get('token');
        $signedIn = $token && \app\common\library\Auth::instance()->init($token);
        $limit = min($signedIn ? 15 : 10, max(1, $this->request->get('latest_limit/d', 10)));
        $latest = (clone $publishedJobs)
            ->join('__XILUJOB_WORK_EXPERIENCE__ experience', 'experience.id = j.work_experience_id', 'LEFT')
            ->join('__XILUJOB_EDUCATION_LEVEL__ education', 'education.id = j.education_level_id', 'LEFT')
            ->join('__XILUJOB_COMPANY_PROPERTIES__ nature', 'nature.id = e.company_type_id', 'LEFT')
            ->join('__XILUJOB_COMPANY_SCALE__ scale', 'scale.id = e.company_scale_id', 'LEFT')
            ->join('__XILUJOB_INDUSTRY_CATEGORY__ industry', 'industry.id = e.industry_category_id', 'LEFT')
            ->field('j.type,experience.name AS work_experience,education.name AS education_level,nature.name AS nature,scale.name AS scale,industry.name AS industry')
            ->order('j.publish_time desc,j.id desc')->limit($limit)->select();
        $jobBenefits = $this->benefitNames('xilujob_job_benefit_relation', 'job_id', array_column($hot, 'id'));
        foreach ($hot as &$job) {
            $job['benefits'] = $jobBenefits[$job['id']] ?? [];
        }
        unset($job);
        PositionCatalog::attachBenefits($latest);

        $companies = $this->companySummaries()->limit(9)->select();
        $companyBenefits = $this->benefitNames('xilujob_enterprise_benefit', 'enterprise_id', array_column($companies, 'enterprise_id'));
        foreach ($companies as &$company) {
            $company['benefits'] = $companyBenefits[$company['enterprise_id']] ?? [];
            unset($company['enterprise_id']);
        }
        unset($company);
        \app\common\library\HomepageTraffic::record('pc', $this->request);
        $this->success('', compact('hot', 'latest', 'companies'));
    }

    public function companies()
    {
        $this->requireGet();
        header('Cache-Control: private, no-store');
        $token = \think\Cookie::get('token');
        if (!$token || !\app\common\library\Auth::instance()->init($token)) {
            $this->error('请先登录', null, 401);
        }
        $page = $this->companySummaries()->paginate(18)->toArray();
        foreach ($page['data'] as &$company) unset($company['enterprise_id']);
        unset($company);
        $this->success('', $page);
    }

    private function companySummaries()
    {
        return Db::name('xilujob_enterprise_info')->alias('e')
            ->join('__XILUJOB_COMPANY_PROFILE__ p', 'p.id = e.company_id')
            ->join('__XILUJOB_COMPANY_PROPERTIES__ nature', 'nature.id = e.company_type_id', 'LEFT')
            ->join('__XILUJOB_COMPANY_SCALE__ scale', 'scale.id = e.company_scale_id', 'LEFT')
            ->join('__XILUJOB_INDUSTRY_CATEGORY__ industry', 'industry.id = e.industry_category_id', 'LEFT')
            ->where('p.audit_status', 1)->whereNull('p.deletetime')->whereNull('e.deletetime')
            ->where('e.company_name', '<>', '')
            ->field('p.id,e.id AS enterprise_id,e.company_name,e.full_name,e.logo,nature.name AS nature,scale.name AS scale,industry.name AS industry')
            ->order('e.id desc');
    }

    private function benefitNames($table, $ownerField, array $ids)
    {
        if (!$ids) {
            return [];
        }
        $benefits = [];
        $rows = Db::name($table)->alias('r')
            ->join('__XILUJOB_BENEFIT__ b', 'b.id = r.benefit_id')
            ->whereIn('r.' . $ownerField, $ids)->field('r.' . $ownerField . ' AS owner_id,b.name')
            ->order('b.id asc')->select();
        foreach ($rows as $row) {
            $benefits[$row['owner_id']][] = $row['name'];
        }
        return $benefits;
    }

    public function company()
    {
        $this->requireGet();
        $id = $this->request->get('id/d', 0);
        $company = Db::name('xilujob_enterprise_info')->alias('e')
            ->join('__XILUJOB_COMPANY_PROFILE__ p', 'p.id = e.company_id')
            ->where('p.id', $id)->where('p.audit_status', 1)
            ->whereNull('p.deletetime')->whereNull('e.deletetime')
            ->field('e.company_name,e.full_name,e.logo,e.address,e.intro')->find();
        if (!$company) {
            $this->error('企业暂不可查看');
        }
        $company['jobs'] = Db::name('xilujob_job')
            ->where('publisher_id', $id)->where('publisher_type', 2)
            ->where('status', 1)->where('black', 0)->whereNull('deletetime')
            ->field('id,job_name,salary_min,salary_max')->order('id desc')->limit(30)->select();
        $this->success('', $company);
    }

    public function services()
    {
        $this->requireGet();
        $category = $this->request->get('category/s', '服务中心');
        if (!in_array($category, self::PUBLIC_ARTICLE_CATEGORIES, true)) {
            $this->error('文章栏目暂不可查看');
        }
        $articles = $this->publishedArticles()->where(function ($query) use ($category) {
                $query->where('c.name', $category)->whereOr('parent.name', $category);
            })
            ->field('n.id,n.title,n.createtime')
            ->order('n.top desc,n.id desc')
            ->paginate(12);
        $this->success('', $articles);
    }

    public function article()
    {
        $this->requireGet();
        $article = $this->publishedArticles()
            ->field('n.id,n.title,n.content,n.createtime')
            ->where('n.id', $this->request->get('id/d', 0))
            ->find();
        if (!$article) {
            $this->error('文章暂不可查看');
        }
        // 在门户按纯文本展示文章，保留编辑器里的段落和换行。
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $article['content']);
        $html = preg_replace('#</(p|div|li|h[1-6])\s*>|<br\s*/?>#i', "\n", $html);
        $article['content'] = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->success('', $article);
    }

    public function resources()
    {
        $this->requireGet();
        $page = max(1, $this->request->get('page/d', 1));
        $articles = $this->publishedArticles(self::RESOURCE_CATEGORIES)
            ->field('n.id,n.title,n.createtime')
            ->order('n.top desc,n.id desc')
            ->paginate(10, false, ['page' => $page]);
        $guide = $page === 1 ? SinglePageContent::publicPage(SinglePageContent::SAFETY_TAG, '') : null;
        $this->success('', [
            'data' => $articles->items(),
            'total' => $articles->total(),
            'guide' => $guide ? [
                'id' => SinglePageContent::SAFETY_TAG,
                'title' => $guide['title'],
                'createtime' => $guide['createtime'],
            ] : null,
        ]);
    }

    public function resource()
    {
        $this->requireGet();
        $id = $this->request->get('id/s', '');
        if ($id === SinglePageContent::SAFETY_TAG) {
            $guide = SinglePageContent::publicPage($id, '');
            if (!$guide) $this->error('资料暂不可查看');
            $this->success('', [
                'id' => $id, 'title' => $guide['title'], 'createtime' => $guide['createtime'],
                'html' => $guide['content'], 'documents' => [],
            ]);
        }

        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $id)) $this->error('资料暂不可查看');
        $article = $this->publishedArticles(self::RESOURCE_CATEGORIES)->where('n.id', (int) $id)
            ->field('n.id,n.title,n.content,n.createtime')->find();
        if (!$article) $this->error('资料暂不可查看');
        $blocks = [];
        $article['html'] = NoticeMarkup::render((string) $article['content'], [], $blocks, '资料图片', true);
        unset($article['content']);
        $article['documents'] = NewsDocuments::items((int) $id);
        $this->success('', $article);
    }

    private function publishedArticles(array $categories = self::PUBLIC_ARTICLE_CATEGORIES)
    {
        // 匹配现有招聘文章分类，已禁用或回收站中的文章不进入门户。
        return Db::name('xilujob_news')->alias('n')
            ->join('__XILUJOB_NEWS_CATEGORY__ c', 'n.news_category_id = c.id')
            ->join('__XILUJOB_NEWS_CATEGORY__ parent', 'parent.id = c.parent_id', 'LEFT')
            ->where(function ($query) use ($categories) {
                $query->whereIn('c.name', $categories)
                    ->whereOr('parent.name', 'in', $categories);
            })
            ->where('n.status', 1)
            ->whereNull('n.deletetime');
    }

    private function requireGet()
    {
        if (!$this->request->isGet()) {
            $this->error('请使用 GET 请求');
        }
    }
}
