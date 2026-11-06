# 从任何目录调用都以脚本所在的仓库为准。遇到文件读取等错误时立即终止，避免漏检后仍显示通过。
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
# 检查范围包括根目录说明、开发文档和任务卡。后续新增文档目录时在这里补充。
$documents = Get-ChildItem -LiteralPath $root -File -Filter '*.md'
$documents += Get-ChildItem -LiteralPath (Join-Path $root 'docs'), (Join-Path $root 'tasks') -File -Filter '*.md' -Recurse

# 检查文档里的相对文件链接，避免重命名后留下无法打开的入口。
foreach ($document in $documents) {
    $content = Get-Content -LiteralPath $document.FullName -Raw -Encoding utf8
    foreach ($link in [regex]::Matches($content, '\]\(([^\s)#]+)(?:#[^)]*)?\)')) {
        $target = $link.Groups[1].Value
        # 外部地址交给单独的网络检查。本地检查只确认目标文件存在，不检查标题锚点。
        if ($target -match '^[a-zA-Z][a-zA-Z0-9+.-]*:') { continue }
        $path = Join-Path $document.DirectoryName ([Uri]::UnescapeDataString($target))
        if (-not (Test-Path -LiteralPath $path)) {
            throw "无效链接：$($document.Name) -> $target"
        }
    }
}

# 对比当前提交，检查已跟踪文件中本次改动的空白格式。未跟踪文件需要先加入 Git 才能纳入这一步。
git -C $root diff --check HEAD
if ($LASTEXITCODE -ne 0) { throw 'Git 差异检查未通过' }
Write-Host "检查通过：$($documents.Count) 份 Markdown 文件的相对链接及 Git 差异格式。"
