<?php

namespace app\admin\library;

use DOMDocument;
use DOMXPath;
use think\Loader;
use think\Request;

final class AdminMenuSearch
{
    /**
     * 从当前管理员生成的导航中查找页面，并复核链接实际指向的后台权限。
     * 菜单自定义地址可指向与菜单规则名不同的控制器，必须按落地页授权。
     */
    public static function find(Auth $auth, Request $request, string $menu, string $query): array
    {
        $query = mb_strtolower(trim($query), 'UTF-8');
        if ($query === '' || mb_strlen($query, 'UTF-8') > 80 || $menu === '') {
            return [];
        }

        $document = new DOMDocument();
        $document->loadHTML('<meta charset="utf-8"><ul>' . $menu . '</ul>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $links = (new DOMXPath($document))->query('//li/a[@addtabs and @url]');
        $results = [];
        foreach ($links as $link) {
            $url = $link->getAttribute('url');
            if (isset($results[$url]) || $link->getAttribute('href') === 'javascript:;') {
                continue;
            }
            $title = trim($link->getElementsByTagName('span')->item(0)->textContent ?? '');
            $terms = [$title, $link->getAttribute('py'), $link->getAttribute('pinyin')];
            if ($title === '' || !self::matches($terms, $query)) {
                continue;
            }
            if (!self::canOpen($auth, $request, $url)) {
                continue;
            }
            $results[$url] = ['title' => $title, 'url' => $url];
            if (count($results) >= 100) {
                break;
            }
        }
        return array_values($results);
    }

    // 侧栏和搜索统一判断最终页面，插件配置由各自的 index 权限控制。
    public static function canOpen(Auth $auth, Request $request, string $url): bool
    {
        $rule = self::targetRule($request, $url);
        if ($rule === '' || !$auth->check($rule)) {
            return false;
        }
        return $rule !== 'auth/rule/index' || $auth->isSuperAdmin();
    }

    // 登录后只回到本后台有权打开的页面，不能复用其他账号的页签。
    public static function loginTarget(Auth $auth, Request $request, string $url): string
    {
        $entry = rtrim($request->baseFile(), '/');
        if ($url === '' || $url === 'index/index') return 'index/index';
        if (strpos($url, '/') !== 0) {
            if (!preg_match('~^[a-z0-9_]+[/.]~i', $url)) return 'index/index';
            $url = $entry . '/' . $url;
        }
        if (strpos($url, $entry . '/') !== 0) return 'index/index';
        $rule = self::targetRule($request, $url);
        if ($rule === '' || in_array($rule, ['index/login','index/logout','index/index'], true)) {
            return 'index/index';
        }
        return self::canOpen($auth, $request, $url) ? $url : 'index/index';
    }

    private static function matches(array $terms, string $query): bool
    {
        foreach ($terms as $term) {
            if (mb_strpos(mb_strtolower($term, 'UTF-8'), $query, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    private static function targetRule(Request $request, string $url): string
    {
        // 只处理站内后台地址。拒绝外链及可能改变目标解析的字符。
        if (!preg_match('~^/(?!/)[^\\\\\x00-\x20"\'<>]+$~D', $url)) {
            return '';
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        $entry = rtrim($request->baseFile(), '/');
        if ($entry !== '' && strpos($path, $entry . '/') === 0) {
            $path = substr($path, strlen($entry));
        }
        $path = preg_replace('~\.html$~i', '', trim($path, '/'));
        // 普通模块入口包含 admin 前缀，绑定到后台的独立入口省略该段。
        if (strpos($path, 'admin/') === 0) {
            $path = substr($path, strlen('admin/'));
        }
        if (!preg_match('~^[a-z0-9_]+(?:[/.][a-z0-9_]+)*$~iD', $path)) {
            return '';
        }

        $parts = preg_split('~[/.]~', strtolower($path));
        $route = implode('/', $parts);
        // 先识别省略 index 的控制器入口，例如 auth/rule 和 xilujob/config。
        $controller = array_slice($parts, 0, -1);
        $class = 'app\\admin\\controller\\' . ($controller ? implode('\\', $controller) . '\\' : '')
            . Loader::parseName(end($parts), 1);
        if (class_exists($class)) {
            return $route . '/index';
        }
        // 显式动作的权限使用与后台控制器相同的路径和命名。
        return $controller ? $route : '';
    }
}
