<?php

namespace app\admin\controller\xilujob;

use app\common\controller\Backend;
use app\common\library\xilujob\AboutTheme;
use app\common\library\xilujob\PcBannerLink;
use think\Config;
use think\Db;
use think\exception\PDOException;
use think\exception\ValidateException;

/**
 * 图片banner
 *
 * @icon fa fa-circle-o
 */
class Banner extends Backend
{

    /**
     * Banner模型对象
     * @var \app\admin\model\xilujob\Banner
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\xilujob\Banner;
        $this->view->assign("statusList", $this->model->getStatusList());
        $this->assignconfig('jsname', 'backend/xilujob/banner-media-v5');
    }

    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */
    public function index()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags']);
        $groups = $this->model->banner_group() + ['pc_index' => ['name' => 'PC 首页'], 'pc_job_fair' => ['name' => 'PC 招聘会']];
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();

            $group = $this->request->get('banner_group/s', '');
            $query = $this->model->where($where);
            if ($group !== '' && isset($groups[$group])) {
                $query->where('group', '=', $group);
            }
            $list = $query->order($sort, $order)->paginate($limit);
            $result = array("total" => $list->total(), "rows" => $list->items());

            return json($result);
        }
        foreach($groups as $key=>&$group) {
            $group['id'] = $key;
        }
        $this->assignconfig('bannerGroups', $groups);
        return $this->view->fetch();
    }

    public function add() {
        if ($this->request->isGet() && $this->request->get('link_picker/s', '') !== '') {
            return $this->linkPicker();
        }
        if($this->request->isPost()) {
            $params = $this->request->post("row/a");
            //$params['city_id'] = $this->siteCity->city_id;
            if ($params) {
                $params = $this->preExcludeFields($params);

                if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
                    $params[$this->dataLimitField] = $this->auth->id;
                }
                $result = false;
                Db::startTrans();
                try {
                    //是否采用模型验证
                    if ($this->modelValidate) {
                        $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                        $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
                        $this->model->validateFailException(true)->validate($validate);
                    }
                    $result = $this->model->allowField(true)->save($params);
                    Db::commit();
                } catch (ValidateException $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                } catch (PDOException $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                } catch (Exception $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success();
                } else {
                    $this->error(__('No rows were inserted'));
                }
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $this->assign('bannerGroups', $this->model->banner_group());
        $this->assign('siteCities', \app\common\model\xilujob\SiteCity::getAll());
        return $this->view->fetch();
    }

    public function edit($ids = null) {
        if ($this->request->isGet() && $this->request->get('link_picker/s', '') !== '') {
            return $this->linkPicker();
        }
        $this->assign('bannerGroups', $this->model->banner_group());
        $this->assign('siteCities', \app\common\model\xilujob\SiteCity::getAll());
        return parent::edit($ids);
    }

    private function linkPicker()
    {
        // 栏目名称和公开详情路由与服务中心、PC 资料管理一致。
        $panels = [
            '园区头条' => 'headlines', '媒体聚焦' => 'media',
            '求职与招聘服务' => 'employment', '系统公告' => 'announcements',
            '服务中心' => 'news', '新手服务' => 'news',
            '资料管理' => 'resource', '资料下载' => 'resource',
        ];
        $query = Db::name('xilujob_news')->alias('n')
            ->join('__XILUJOB_NEWS_CATEGORY__ c', 'n.news_category_id=c.id')
            ->join('__XILUJOB_NEWS_CATEGORY__ parent', 'parent.id=c.parent_id', 'LEFT')
            ->where(function ($scope) use ($panels) {
                $scope->whereIn('c.name', array_keys($panels))->whereOr('parent.name', 'in', array_keys($panels));
            })
            ->where('n.status', 1)->whereNull('n.deletetime');
        if ($this->request->get('link_picker/s') === 'categories') {
            $categories = $query->field('c.id,c.name')->group('c.id,c.name')->order('c.name,c.id')->select();
            return json(['categories' => $categories])->header('Cache-Control', 'no-store');
        }
        $category = $this->request->get('category_id/d', 0);
        if ($category <= 0) return json(['articles' => []]);
        $keyword = trim($this->request->get('keyword/s', ''));
        if ($keyword !== '') $query->where('n.title', 'like', '%' . mb_substr($keyword, 0, 60) . '%');
        $articles = $query->where('c.id', $category)
            ->field('n.id,n.title,c.name AS category,parent.name AS parent_category')
            ->order('n.id desc')->limit(50)->select();
        $links = [];
        foreach ($articles as $article) {
            $panel = $panels[$article['category']] ?? $panels[$article['parent_category']];
            $id = (int) $article['id'];
            $links[] = [
                'title' => $article['title'],
                'url' => $panel === 'resource' ? '/pc/#/dataManageDetail?id=' . $id
                    : AboutTheme::URL . '&panel=' . $panel . '&article=' . $id . '#service-content',
            ];
        }
        return json(['articles' => $links])->header('Cache-Control', 'no-store');
    }

    protected function preExcludeFields($params)
    {
        $platform = $params['platform'] ?? null;
        unset($params['platform']);
        if (in_array($platform, ['pc', 'pc_job_fair'], true)) {
            $params['group'] = $platform === 'pc' ? 'pc_index' : 'pc_job_fair';
            $params['city_id'] = 0;
            $params['minapp_url'] = '';
        } elseif ($platform === 'minapp' && in_array($params['group'] ?? '', ['pc_index', 'pc_job_fair'], true)) {
            $params['group'] = 'index';
        }
        if (in_array($params['group'] ?? '', ['pc_index', 'pc_job_fair'], true) && array_key_exists('url', $params)) {
            $url = PcBannerLink::normalize($params['url']);
            if ($url === null) $this->error('请输入有效链接，支持 HTTP、HTTPS 或以 / 开头的本站路径，最多 255 字符。');
            $params['url'] = $url;
        }
        if (isset($params['image'])) {
            $path = (string) $params['image'];
            $suffix = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            $isVideo = in_array($suffix, ['mp4', 'webm'], true);
            if (in_array($params['group'] ?? '', ['pc_index', 'pc_job_fair', 'exam_index'], true)) {
                if (!preg_match('#^/uploads/[a-zA-Z0-9/_-]+\.(?:jpe?g|png|webp|gif|bmp|mp4|webm)$#iD', $path)) {
                    $this->error('请上传本站图片或 MP4、WebM 视频。');
                }
            } elseif ($isVideo) {
                $this->error('视频轮播仅支持 PC 端和小程序招考首页。');
            }
            if (!$isVideo) $params['video_cover'] = '';
        }
        if (isset($params['video_cover'])) {
            $poster = trim((string) $params['video_cover']);
            if ($poster !== '' && !preg_match('#^/uploads/[a-zA-Z0-9/_-]+\.(?:jpe?g|png|webp|gif|bmp)$#iD', $poster)) {
                $this->error('请上传或选择本站图片作为视频封面。');
            }
            $params['video_cover'] = $poster;
        }
        return parent::preExcludeFields($params);
    }

}
