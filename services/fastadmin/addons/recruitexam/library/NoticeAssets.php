<?php
namespace addons\recruitexam\library;

use think\Db;

class NoticeAssets
{
    const TYPES = [
        'image' => ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
        'video' => ['mp4' => 'video/mp4', 'webm' => 'video/webm'],
        'document' => [
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
    ];
    const MAX_MB = ['image' => 5, 'video' => 20, 'document' => 10];
    private const TABLES = [
        'notice' => 'recruitexam_notice_asset', 'theme' => 'xilujob_theme_asset',
        'single-page' => 'xilujob_single_page_asset', 'news' => 'xilujob_news_asset',
        'bulletin' => 'recruitexam_bulletin_asset',
    ];
    private const NEWS_DOCUMENTS = [
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'txt' => 'text/plain',
        'zip' => 'application/zip',
    ];

    public static function upload($file, $kind, $admin, string $scope = 'notice', int $bulletinId = 0)
    {
        if (!isset(self::TYPES[$kind]) || !$file) {
            throw new \InvalidArgumentException('请选择要上传的文件');
        }
        $info = $file->getInfo();
        $name = mb_substr(basename(str_replace('\\', '/', $info['name'])), 0, 180);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $ext = strtolower(pathinfo($info['name'], PATHINFO_EXTENSION));
        $types = self::TYPES[$kind];
        if ($scope === 'news' && $kind === 'document') {
            $types += self::NEWS_DOCUMENTS;
        }
        $mime = $types[$ext] ?? '';
        $path = $info['tmp_name'];
        $size = (int) $info['size'];
        if (($info['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($path) || $size < 1 || $size > self::MAX_MB[$kind] * 1048576) {
            throw new \InvalidArgumentException('上传失败，文件大小上限为 ' . self::MAX_MB[$kind] . ' MB');
        }
        if (!$mime || !self::validContent($path, $kind, $ext, $mime)) {
            throw new \InvalidArgumentException('文件内容与支持的格式不符');
        }
        $storage = bin2hex(random_bytes(20));
        $target = Materials::root() . DIRECTORY_SEPARATOR . $scope . '-' . $storage . '.bin';
        if (!move_uploaded_file($path, $target)) {
            throw new \RuntimeException('上传文件保存失败');
        }
        chmod($target, 0600);
        try {
            $binding = $scope === 'bulletin' ? ['bulletin_id' => $bulletinId] : [];
            $id = Db::name(self::TABLES[$scope])->insertGetId([
                'admin_id' => $admin, 'kind' => $kind, 'storage_key' => $storage, 'mime' => $mime,
                'extension' => $ext, 'bytes' => $size, 'original_name' => $name, 'created_at' => time(),
            ] + $binding);
        } catch (\Throwable $error) {
            unlink($target);
            throw $error;
        }
        return ['id' => $id, 'name' => $name, 'kind' => $kind]
            + ($scope === 'bulletin' ? ['storage_key' => $storage] : []);
    }

    private static function validContent($path, $kind, $ext, $mime)
    {
        if ($kind === 'image') {
            $image = @getimagesize($path);
            return ($image['mime'] ?? '') === $mime;
        }
        if ($kind === 'video') {
            if (class_exists(\finfo::class)) {
                return (new \finfo(FILEINFO_MIME_TYPE))->file($path) === $mime;
            }
            $header = file_get_contents($path, false, null, 0, 512);
            return $ext === 'mp4' ? substr($header, 4, 4) === 'ftyp' : substr($header, 0, 4) === "\x1A\x45\xDF\xA3" && strpos($header, 'webm') !== false;
        }
        if ($ext === 'pdf') {
            return file_get_contents($path, false, null, 0, 5) === '%PDF-';
        }
        if ($ext === 'txt') {
            $text = file_get_contents($path);
            return $text !== false && !preg_match('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', $text)
                && (mb_check_encoding($text, 'UTF-8') || mb_check_encoding($text, 'GB18030'));
        }
        // 检查压缩文件和 Office 包的目录，不在服务器上解压。
        if (!class_exists(\ZipArchive::class)) {
            return false;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CHECKCONS) !== true) {
            return false;
        }
        $officeFiles = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'];
        $ok = $ext === 'zip';
        if (isset($officeFiles[$ext])) {
            $entry = $officeFiles[$ext];
            $ok = $zip->locateName('[Content_Types].xml') !== false
                && $zip->locateName($entry) !== false
                && $zip->locateName(dirname($entry) . '/vbaProject.bin', \ZipArchive::FL_NOCASE) === false;
        }
        $zip->close();
        return $ok;
    }

    // 地址可同时供网页与小程序使用。下载请求仍须经过招考账号鉴权。
    public static function url($id, $download = false, $domain = '')
    {
        return $domain . '/index.php?s=/api/recruitexam.exam/notice_' . ($download ? 'download' : 'media') . '&id=' . (int) $id;
    }

    public static function serve($id, $download, $range)
    {
        $asset = Db::name('recruitexam_notice_asset')->alias('a')
            ->join('__RECRUITEXAM_EXAM__ e', 'e.id=a.exam_id')
            ->where(['a.id' => $id, 'e.visibility' => 'published'])
            ->where('a.slot', $download ? '=' : 'in', $download ? 'document' : ['body', 'cover', 'video'])
            ->field('a.*')->find();
        return $asset ? self::stream($asset, $download, $range) : response('', 404);
    }

    public static function stream(array $asset, bool $download, string $range, string $scope = 'notice')
    {
        if (!preg_match('/^[a-f0-9]{40}$/D', $asset['storage_key']) || ($asset['kind'] === 'document') !== $download) {
            return response('', 404);
        }
        $id = (int) $asset['id'];
        $path = Materials::root() . DIRECTORY_SEPARATOR . $scope . '-' . $asset['storage_key'] . '.bin';
        if (is_link($path) || !is_file($path) || filesize($path) !== (int) $asset['bytes']) {
            return response('', 404);
        }
        $size = (int) $asset['bytes'];
        $headers = [
            'Content-Type' => $asset['mime'], 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => 'sandbox',
            'Content-Disposition' => $download
                ? 'attachment; filename="notice-' . $id . '.' . $asset['extension'] . '"; filename*=UTF-8' . "''" . rawurlencode($asset['original_name'])
                : 'inline',
            'Accept-Ranges' => 'bytes',
        ];
        if ($range === '') {
            return response(file_get_contents($path), 200, $headers);
        }
        if (!preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $parts) || ($parts[1] === '' && (int) $parts[2] < 1)) {
            return response('', 416, ['Content-Range' => 'bytes */' . $size]);
        }
        $start = $parts[1] === '' ? max(0, $size - (int) $parts[2]) : (int) $parts[1];
        $end = $parts[1] === '' || $parts[2] === '' ? $size - 1 : min($size - 1, (int) $parts[2]);
        if ($start > $end) {
            return response('', 416, ['Content-Range' => 'bytes */' . $size]);
        }
        $headers['Content-Range'] = "bytes $start-$end/$size";
        return response(file_get_contents($path, false, null, $start, $end - $start + 1), 206, $headers);
    }
}
