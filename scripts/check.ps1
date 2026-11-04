$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$documents = Get-ChildItem -LiteralPath $root -File -Filter '*.md'
$documents += Get-ChildItem -LiteralPath (Join-Path $root 'docs'), (Join-Path $root 'tasks') -File -Filter '*.md' -Recurse

# 检查文档里的相对文件链接，避免重命名后留下无法打开的入口。
foreach ($document in $documents) {
    $content = Get-Content -LiteralPath $document.FullName -Raw -Encoding utf8
    foreach ($link in [regex]::Matches($content, '\]\(([^\s)#]+)(?:#[^)]*)?\)')) {
        $target = $link.Groups[1].Value
        if ($target -match '^[a-zA-Z][a-zA-Z0-9+.-]*:') { continue }
        $path = Join-Path $document.DirectoryName ([Uri]::UnescapeDataString($target))
        if (-not (Test-Path -LiteralPath $path)) {
            throw "无效链接：$($document.Name) -> $target"
        }
    }
}

git -C $root diff --check HEAD
if ($LASTEXITCODE -ne 0) { throw 'Git 差异检查未通过' }
Write-Host "检查通过：$($documents.Count) 份 Markdown 文件的相对链接及 Git 差异格式。"
