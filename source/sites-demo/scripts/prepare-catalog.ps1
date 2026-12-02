$ErrorActionPreference = 'Stop'
$catalogSource = Join-Path $PSScriptRoot '..\..\reloop-source\reloop-tech-backend-main\v2\products-reloop-500-v2.csv'
$sourceRows = Import-Csv -LiteralPath $catalogSource
$selectedRows = @($sourceRows | Where-Object { $_.availability_source -eq 'IN_STOCK' -and [decimal]$_.price_vnd -gt 0 } | Group-Object category | ForEach-Object { $_.Group | Select-Object -First 10 })
$catalogRows = @()
$modelNames = @{}
$counter = 0
foreach ($sourceRow in $selectedRows) {
    $counter++
    if (-not $modelNames.ContainsKey($sourceRow.model_name)) { $modelNames[$sourceRow.model_name] = $modelNames.Count + 1 }
    $listingId = 'a1000000-0000-4000-8000-' + $counter.ToString('000000000000')
    $specs = @{}
    try { $rawSpecs = $sourceRow.specs_json | ConvertFrom-Json -AsHashtable; foreach ($specKey in $rawSpecs.Keys) { $decodedKey = [regex]::Replace($specKey, '\\u([0-9a-fA-F]{4})', { param($m) [char][Convert]::ToInt32($m.Groups[1].Value,16) }); $decodedValue = [regex]::Replace([string]$rawSpecs[$specKey], '\\u([0-9a-fA-F]{4})', { param($m) [char][Convert]::ToInt32($m.Groups[1].Value,16) }); $specs[$decodedKey] = $decodedValue } } catch {}
    $gallery = @($sourceRow.image_url)
    try { $gallery = @($sourceRow.gallery_urls_json | ConvertFrom-Json) } catch {}
    $catalogRows += [ordered]@{ listing_id=$listingId; model_id=$modelNames[$sourceRow.model_name]; title=$sourceRow.title; price=[int]$sourceRow.price_vnd; original_price=[int]$sourceRow.original_price_vnd; status='ACTIVE'; grade_code='GRADE_A'; grade_label_vn='98% · Thiết bị demo'; image_url=$sourceRow.image_url; gallery_urls=$gallery; is_demo=$true; source_condition=$sourceRow.condition_label_source; description='Thiết bị minh họa của bản demo ReLoop. Giá và thông số tham khảo từ catalog được cung cấp; hồ sơ kiểm định là dữ liệu mô phỏng.'; source_url=$sourceRow.source_url; source_specs=$specs; specs=@{storage_gb=[int]$sourceRow.storage_gb;ram_gb=[int]$sourceRow.ram_gb;color=$sourceRow.color}; device_unit=@{product_model=@{model_name=$sourceRow.model_name;brand=@{name=$sourceRow.brand};category=@{name=$sourceRow.category}}}; device_passport_tab=@{passport_code=('DEMO-'+$counter.ToString('00000'));verified_at='2026-11-15T00:00:00Z';grade_badge=@{badge_text='Hồ sơ minh họa';criteria='Checklist mô phỏng để trình bày luồng kiểm định. Không phải kết quả kiểm định thiết bị thực tế.'};checklist=@(@{component_name='Ngoại hình';status='OBSERVED';note='Tình huống minh họa 98%'},@{component_name='Màn hình';status='OBSERVED';note='Dữ liệu demo — chưa kiểm định thực tế'},@{component_name='Pin & sạc';status='OBSERVED';note='Dữ liệu demo — chưa kiểm định thực tế'},@{component_name='Kết nối & camera';status='OBSERVED';note='Dữ liệu demo — chưa kiểm định thực tế'})} }
}
$seedFolder = Join-Path $PSScriptRoot '..\seed'
New-Item -ItemType Directory -Path $seedFolder -Force | Out-Null
$catalogJson = ConvertTo-Json -InputObject @($catalogRows) -Depth 15 -Compress
[IO.File]::WriteAllText((Join-Path $seedFolder 'catalog.json'),$catalogJson,[Text.UTF8Encoding]::new($false))
Write-Output ('Prepared ' + $catalogRows.Count + ' demo products from the supplied catalog.')
