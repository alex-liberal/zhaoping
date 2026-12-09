<?php

namespace app\admin\controller\laborarchive;

use app\admin\model\AdminLog;
use app\common\controller\Backend;
use PhpOffice\PhpSpreadsheet\IOFactory;
use think\Db;

class Person extends Backend
{
    use \addons\laborarchive\ArchiveFiles;
    public function people(){return $this->index();}
    public function index()
    {
        AdminLog::setContent('访问劳务档案');
        $draft = [];
        $listOnly = strtolower($this->request->action()) === 'people';
        // 列表与编辑共用实现，不能通过列表地址提交维护表单。
        $page = $listOnly ? 'people' : 'index';
        if (!$this->auth->check('laborarchive/person/'.$page)) {
            $this->error('无权访问');
        }
        $message = '';
        if ($this->request->isPost()) {
            $action = $this->request->post('action/s');
            if (($listOnly && $action !== 'delete')
                || ($action === 'delete' && (!$listOnly || !$this->auth->check('laborarchive/person/delete')))
                || (in_array($action, ['salary','insurance'], true) && !$this->auth->check('laborarchive/person/template'))) {
                $this->error('无权访问');
            }
            $this->token();
            try {
                AdminLog::setContent('劳务档案操作：' . $action);
                if($action==='maintain'){
                    $pid=$this->request->post('person_id/d',0);if(!$pid||!Db::name('laborarchive_person')->find($pid))$this->error('档案不存在');
                    $lease=bin2hex(random_bytes(32));\think\Session::set('labor_maintain_'.$pid,['token'=>$lease,'expires'=>time()+900]);return json(['code'=>1,'data'=>['maintenance_token'=>$lease,'__token__'=>$this->request->token()]]);
                }
                if(in_array($action,['upload','delete'],true)){
                    try{$result=$this->extraAction($action);$result['__token__']=$this->request->token();return json(['code'=>1,'data'=>$result]);}
                    catch(\Throwable $e){return json(['code'=>0,'msg'=>$e instanceof \InvalidArgumentException?$e->getMessage():'操作失败，请重试','data'=>['__token__'=>$this->request->token()]]);}
                }
                if (in_array($action, ['identity','contract','salary','insurance','save'], true)) {
                    AdminLog::setContent('劳务档案操作：' . $action);
                }
                switch ($action) {
                    case 'identity':
                        $draft = $this->readIdentity();
                        $message = '已提取候选姓名，请对照身份证确认后保存';
                        break;
                    case 'contract':
                        $draft = $this->readContract();
                        $message = '已提取候选字段，请对照合同确认后保存';
                        break;
                    case 'salary':
                    case 'insurance':
                        $message = '已导入 ' . $this->importComponents($this->request->post('action/s')) . ' 条构成明细';
                        break;
                    case 'save':
                        $savedId = $this->savePerson();
                        break;
                    default:
                        throw new \InvalidArgumentException('无效操作');
                }
            } catch (\InvalidArgumentException $error) {
                $message = $error->getMessage();
            } catch (\Throwable $error) {
                $message = '操作失败，请检查文件格式、字段和人员编号';
            }
            if (!empty($savedId)) {
                // 保存后用 GET 展示新档案，刷新页面时不会重复提交新增表单。
                \think\Session::flash('labor_archive_saved', $savedId);
                $frame = IS_DIALOG ? 'dialog' : 'addtabs';
                return redirect(url('laborarchive.person/index', ['id' => $savedId, $frame => 1]), 303);
            }
        }
        $id = $listOnly ? 0 : $this->request->get('id/d', 0);
        if ($id && (int) \think\Session::get('labor_archive_saved') === $id) {
            $message = '档案已保存';
        }
        $record = $id ? Db::name('laborarchive_person')->find($id) : [];
        $query = Db::name('laborarchive_person');
        $expiry = $this->request->get('expiry/s', '');
        $days=max(1,min(3650,$this->request->get('days/d',30)));
        if(in_array($expiry,['30','60','90','custom'],true)){$days=$expiry==='custom'?$days:(int)$expiry;$query->whereBetween('contract_end',[date('Y-m-d'),date('Y-m-d',strtotime('+'.$days.' days'))]);}
        if ($expiry === 'soon') {
            $query->whereBetween('contract_end', [date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))]);
        } elseif ($expiry === 'expired') {
            $query->where('contract_end', '<', date('Y-m-d'));
        }
        $this->view->assign([
            'draft' => $draft + ($record ?: []) + array_fill_keys(['id','staff_no','contract_no','name','category','unit','phone','contract_start','contract_end','identity_no','registered_address','current_address','signing_date'], ''),
            'expiry'=>$expiry,'days'=>$days,'attachments'=>$record?Db::name('laborarchive_attachment')->where('person_id',$id)->select():[],
            'listOnly'=>$listOnly,
            'records' => $query->order('id desc')->paginate(20, false, ['query' => ['expiry' => $expiry,'days'=>$days]]),
            'components' => $record ? Db::name('laborarchive_component')->where('person_id', $id)->order('period desc,kind,item')->limit(200)->select() : [],
            'message' => $message,
            'today' => date('Y-m-d'),
            'soon' => date('Y-m-d', strtotime('+30 days')),
        ]);
        return $this->view->fetch('laborarchive/person/index');
    }

    private function savePerson()
    {
        $id = $this->request->post('id/d', 0);
        if($id)$this->requireMaintenance($id);
        $data = [];
        foreach (['contract_no'=>100,'name'=>60,'unit'=>150,'phone'=>30,'identity_no'=>18,'registered_address'=>255,'current_address'=>255,'signing_date'=>10] as $field => $length) {
            $value = trim($this->request->post($field . '/s', ''));
            if (($value === '' && in_array($field,['name','unit'])) || mb_strlen($value) > $length) {
                throw new \InvalidArgumentException('请检查姓名、单位、电话和合同编号长度');
            }
            $data[$field] = $value;
        }
        $data['category'] = $this->request->post('category/s', '');
        if (!in_array($data['category'], ['dispatch','outsourced'], true)) {
            throw new \InvalidArgumentException('请选择人员类型');
        }
        foreach (['contract_start','contract_end'] as $field) {
            $value = $this->request->post($field . '/s', '');
            if ($value && !$this->dateValue($value)) {
                throw new \InvalidArgumentException('合同日期格式无效');
            }
            $data[$field] = $value ?: null;
        }
        if ($data['contract_start'] && $data['contract_end'] && $data['contract_start'] > $data['contract_end']) {
            throw new \InvalidArgumentException('合同结束日期不能早于开始日期');
        }
        $data['updated_at'] = time();
        if($data['identity_no']&&!preg_match('/^\d{17}[0-9Xx]$/D',$data['identity_no']))throw new \InvalidArgumentException('身份证号码须为18位');
        if($data['signing_date']&&!$this->dateValue($data['signing_date']))throw new \InvalidArgumentException('签约日期无效');
        if ($id) {
            if(!Db::name('laborarchive_person')->find($id))throw new \InvalidArgumentException('档案不存在');
            // staff_no不从请求中读取，维护人员信息时同样不能修改系统编号。
            Db::name('laborarchive_person')->where('id', $id)->update($data);
        } else {
            $id=Db::transaction(function()use($data){
                // 事务内先插入随机占位编号，再以数据库自增ID生成最终编号。
                // 自增主键与staff_no唯一索引共同保证并发创建不会重号。
                $newId=Db::name('laborarchive_person')->insertGetId($data+['staff_no'=>'TMP-'.bin2hex(random_bytes(16)),'created_at'=>time()]);
                Db::name('laborarchive_person')->where('id',$newId)->update(['staff_no'=>'LW-'.date('Ymd').'-'.str_pad((string)$newId,8,'0',STR_PAD_LEFT)]);
                return $newId;
            });
        }
        $pending=\think\Session::get('labor_pending')?:[];
        $selected=array_intersect(array_map('intval',$this->request->post('attachment_ids/a',[])),$pending);
        if($selected)Db::name('laborarchive_attachment')->where('id','in',$selected)->where('person_id',0)->update(['person_id'=>$id]);
        \think\Session::set('labor_pending',array_values(array_diff($pending,$selected)));
        \think\Session::delete('labor_maintain_'.$id);
        return $id;
    }

    protected function dateValue($value)
    {
        if (!preg_match('/^(\d{4})[-年\/.](\d{1,2})[-月\/.](\d{1,2})日?$/u', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $parts[1], $parts[2], $parts[3]);
    }

    protected function upload($extensions)
    {
        $file = $this->request->file('source');
        if (!$file || $file->getSize() > 5 * 1024 * 1024 || !in_array(strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION)), $extensions, true)) {
            throw new \InvalidArgumentException('请选择正确格式且不超过 5 MB 的文件');
        }
        return $file;
    }

    protected function readContract()
    {
        $file = $this->upload(['doc','docx','txt','jpg','jpeg','png','gif','bmp','webp','tif','tiff','pdf']);
        $path = $file->getRealPath();
        if (strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION)) === 'docx') {
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
                throw new \InvalidArgumentException('无法读取 DOCX');
            }
            try {
                $entry = $zip->statName('word/document.xml');
                if (!$entry || $entry['size'] > 2097152) {
                    throw new \InvalidArgumentException('合同正文缺失或过大');
                }
                $xml = simplexml_load_string($zip->getFromName('word/document.xml'), 'SimpleXMLElement', LIBXML_NONET);
                $paragraphs = [];
                if ($xml) {
                    foreach ($xml->xpath('//*[local-name()="p"]') as $paragraph) {
                        $paragraphs[] = implode('', array_map('strval', $paragraph->xpath('.//*[local-name()="t"]')));
                    }
                }
                $text = implode("\n", $paragraphs);
            } finally {
                $zip->close();
            }
        } elseif(strtolower(pathinfo($file->getInfo('name'),PATHINFO_EXTENSION))==='doc') {
            $text=\addons\laborarchive\Ocr::doc($path);
        } elseif(in_array(strtolower(pathinfo($file->getInfo('name'),PATHINFO_EXTENSION)),['jpg','jpeg','png','gif','bmp','webp','tif','tiff'])) {
            $text=$this->recognizeImage($path);
        } elseif(strtolower(pathinfo($file->getInfo('name'),PATHINFO_EXTENSION))==='pdf') {
            $text=\addons\laborarchive\Ocr::pdf($path);
        } else {
            $text = file_get_contents($path);
        }
        $draft = [];
        // 保留行边界，避免编号留空时把下一行姓名或单位当作编号。
        if (preg_match_all('/(?:合同编号|合同号码|合约编号)(?:\h*[:：]\h*|\h+)([^\s，。；：:、]++)(?!\h*[:：])/u', $text, $matches)) {
            foreach ($matches[1] as $number) {
                if (mb_strlen($number) <= 100 && preg_match('/[\p{L}\p{N}]/u', $number)
                    && !in_array(mb_strtoupper($number), ['无', '无编号', '暂无', '待填', '待填写', '未填写', '待定', '留空', '不适用', 'N/A'], true)) {
                    $draft['contract_no'] = $number;
                    break;
                }
            }
        }
        $text = preg_replace('/[ \t\r\n]+/u', ' ', $text) ?? '';
        if (preg_match('/(?:人员姓名|乙方姓名|姓名)\s*[:：]\s*([\p{Han}·]{2,20})/u', $text, $match)) {
            $draft['name'] = $match[1];
        }
        if (preg_match('/(?:合作单位名称|合作单位|合作方|乙方名称|用工单位|所在单位|甲方名称|甲方)\s*[:：]\s*([^\s，。；]{2,150})/u', $text, $match)) {
            $draft['unit'] = $match[1];
        }
        if (preg_match('/(?:联系电话|手机)\s*[:：]\s*(1\d{10})/u', $text, $match)) {
            $draft['phone'] = $match[1];
        }
        $date = '\d{4}[-年\/.]\d{1,2}[-月\/.]\d{1,2}日?';
        if(preg_match('/(?:签约日期|签订日期|签约时间)\s*[:：]?\s*('.$date.')/u',$text,$m))$draft['signing_date']=$this->dateValue($m[1]);
        if (preg_match('/(' . $date . ')\s*(?:起)?\s*(?:至|到|—|~|－)\s*(' . $date . ')/u', $text, $match)) {
            $draft['contract_start'] = $this->dateValue($match[1]);
            $draft['contract_end'] = $this->dateValue($match[2]);
        }
        if (!array_filter($draft)) {
            throw new \InvalidArgumentException('未识别到合同字段，请使用含文字的 DOCX 或 UTF-8 TXT');
        }
        return $draft;
    }

    private function readIdentity()
    {
        $file = $this->upload(['jpg','jpeg','png','gif','bmp','webp','tif','tiff']);
        $path = $file->getRealPath();
        $image = @getimagesize($path);
        if (!$image || !in_array($image[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP, IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true)
            || $image[0] > 4000 || $image[1] > 4000) {
            throw new \InvalidArgumentException('请上传最长边不超过 4000 像素的 JPG、PNG、GIF、BMP、WebP 或 TIFF');
        }
        $text=preg_replace('/[^\S\r\n]+/u','',$this->recognizeImage($path))??'';
        $draft=[];
        if(preg_match('/姓名[:：]?\s*([\p{Han}·]{2,20}?)(?=性别|民族|出生|住址|\r?\n|$)/u',$text,$match))$draft['name']=$match[1];
        if(preg_match('/\d{17}[0-9Xx]/',$text,$match))$draft['identity_no']=strtoupper($match[0]);
        if(preg_match('/住址[:：]?(.+?)(?=公民身份|身份号码|\d{17}|$)/us',$text,$match))$draft['registered_address']=preg_replace('/\s+/u','',$match[1]);
        return $draft;
    }

    private function recognizeImage($path) { return \addons\laborarchive\Ocr::image($path); }

    private function importComponents($kind)
    {
        $file = $this->upload(['csv','xlsx']);
        $extension = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
        $path = $file->getRealPath();
        if ($extension === 'csv') {
            $stream = fopen($path, 'rb');
            if (!$stream) {
                throw new \InvalidArgumentException('无法读取 CSV');
            }
            $rows = [];
            try {
                while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    if (count($row) === 1 && trim((string) $row[0]) === '') {
                        continue;
                    }
                    if (count($row) !== 4 || count($rows) >= 1001) {
                        throw new \InvalidArgumentException('CSV 每行须有四列，明细不超过 1000 条');
                    }
                    $rows[] = $row;
                }
            } finally {
                fclose($stream);
            }
        } else {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $dimensions = $reader->listWorksheetInfo($path);
            if (count($dimensions) !== 1 || $dimensions[0]['totalRows'] > 1001 || $dimensions[0]['totalColumns'] !== 4) {
                throw new \InvalidArgumentException('请使用单工作表、四列且最多 1000 条明细的模板');
            }
            $book = $reader->load($path);
            try {
                $rows = $book->getActiveSheet()->toArray(null, false, false);
            } finally {
                $book->disconnectWorksheets();
            }
        }
        $head = array_map(function ($value) { return trim(ltrim((string) $value, "\xEF\xBB\xBF")); }, array_shift($rows) ?: []);
        if ($head !== ['人员编号','月份','项目','金额']) {
            throw new \InvalidArgumentException('表头必须依次为：人员编号、月份、项目、金额');
        }
        return Db::transaction(function () use ($rows, $kind) {
            $count = 0;
            foreach ($rows as $offset => $row) {
                [$staff, $period, $item, $amount] = array_map(function ($value) { return trim((string) $value); }, $row);
                if ($staff === '' && $period === '' && $item === '' && $amount === '') {
                    continue;
                }
                $person = Db::name('laborarchive_person')->where('staff_no', $staff)->value('id');
                if (!$person || !preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $period) || $item === '' || mb_strlen($item) > 80 || !preg_match('/^-?\d{1,10}(\.\d{1,2})?$/', $amount)) {
                    throw new \InvalidArgumentException('第 ' . ($offset + 2) . ' 行人员编号、月份、项目或金额无效，本次未导入');
                }
                Db::name('laborarchive_component')->insert([
                    'person_id'=>$person,'kind'=>$kind,'period'=>$period,'item'=>$item,'amount'=>$amount,
                ], true);
                $count++;
            }
            return $count;
        });
    }
}
