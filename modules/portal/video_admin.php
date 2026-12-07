<?php
require_once dirname(__DIR__, 2) . '/core/db_connect.php';
require_once dirname(__DIR__, 2) . '/core/video_library.php';
if (!in_array($_SESSION['user_role'] ?? '', ['admin', 'super_admin'], true)) {
    header('Location: ' . (defined('BASE_PATH') ? BASE_PATH : '') . '/login.php'); exit;
}
$base = defined('BASE_PATH') ? BASE_PATH : '';
$message = '';
$error = '';
$editing = null;
$categoryEditing = null;
$search = '';
$page = 1;
$perPage = 12;
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!require_csrf()) { http_response_code(403); exit('Session expired. Please reload and try again.'); }
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save_video') {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $youtubeUrl = trim((string)($_POST['youtube_url'] ?? ''));
            $youtubeId = jdm_youtube_id($youtubeUrl);
            $published = isset($_POST['is_published']) ? 1 : 0;
            $featured = isset($_POST['is_featured']) ? 1 : 0;
            $categoryCheck = $pdo->prepare('SELECT 1 FROM video_categories WHERE id=?'); $categoryCheck->execute([$categoryId]);
            if ($title === '' || mb_strlen($title, 'UTF-8') > 200 || $youtubeId === null || !$categoryCheck->fetchColumn()) {
                throw new RuntimeException('Enter a title (up to 200 characters), choose a category, and provide a valid YouTube video URL.');
            }
            if (mb_strlen($description, 'UTF-8') > 10000) throw new RuntimeException('Description must be 10,000 characters or fewer.');
            if ($id > 0) {
                $find = $pdo->prepare('SELECT id,is_published FROM videos WHERE id=?'); $find->execute([$id]); $old = $find->fetch();
                if (!$old) throw new RuntimeException('That video could not be found.');
                $sql = 'UPDATE videos SET title=?,description=?,category_id=?,youtube_id=?,youtube_url=?,is_published=?,is_featured=?,published_at=CASE WHEN ?=0 THEN NULL WHEN published_at IS NULL THEN CURRENT_TIMESTAMP ELSE published_at END WHERE id=?';
                $pdo->prepare($sql)->execute([$title, $description ?: null, $categoryId, $youtubeId, $youtubeUrl, $published, $featured, $published, $id]);
                $message = 'Video updated. Its public link was preserved.';
            } else {
                $slugBase = jdm_video_slug($title); $slug = $slugBase; $n = 2;
                $check = $pdo->prepare('SELECT 1 FROM videos WHERE slug=? OR youtube_id=?');
                do { $check->execute([$slug, $youtubeId]); $duplicate = $check->fetchColumn(); if ($duplicate) $slug = $slugBase . '-' . $n++; } while ($duplicate && $n < 1000);
                if ($duplicate) throw new RuntimeException('Could not create a unique video URL.');
                $stmt = $pdo->prepare('INSERT INTO videos (category_id,title,slug,description,youtube_id,youtube_url,is_published,is_featured,created_by,published_at) VALUES (?,?,?,?,?,?,?,?,?,IF(?=1,CURRENT_TIMESTAMP,NULL))');
                $stmt->execute([$categoryId,$title,$slug,$description ?: null,$youtubeId,$youtubeUrl,$published,$featured,(int)($_SESSION['user_id'] ?? 0),$published]);
                $message = 'Video added successfully.';
            }
        } elseif ($action === 'delete_video') {
            $id = (int)($_POST['id'] ?? 0); $stmt = $pdo->prepare('DELETE FROM videos WHERE id=?'); $stmt->execute([$id]);
            if (!$stmt->rowCount()) throw new RuntimeException('Video not found.');
            $message = 'JDM video reference deleted. The YouTube video is unchanged.';
        } elseif ($action === 'save_category') {
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 100) throw new RuntimeException('Enter a category name up to 100 characters.');
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $categoryDescription = trim((string)($_POST['description'] ?? ''));
            if (mb_strlen($categoryDescription, 'UTF-8') > 500) throw new RuntimeException('Category description must be 500 characters or fewer.');
            if ($categoryId > 0) {
                $pdo->prepare('UPDATE video_categories SET name=?,description=? WHERE id=?')->execute([$name,$categoryDescription ?: null,$categoryId]); $message = 'Category updated.';
            } else {
                $slugBase = jdm_video_slug($name); $slug = $slugBase; $i = 2;
                $check = $pdo->prepare('SELECT 1 FROM video_categories WHERE slug=?');
                do { $check->execute([$slug]); $exists = $check->fetchColumn(); if ($exists) $slug = $slugBase . '-' . $i++; } while ($exists && $i < 1000);
                $pdo->prepare('INSERT INTO video_categories (name,slug,description) VALUES (?,?,?)')->execute([$name,$slug,$categoryDescription ?: null]); $message = 'Category added.';
            }
        } elseif ($action === 'delete_category') {
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $assigned = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE category_id=?'); $assigned->execute([$categoryId]);
            if ((int)$assigned->fetchColumn() > 0) throw new RuntimeException('Move or delete the videos in this category before deleting it.');
            $pdo->prepare('DELETE FROM video_categories WHERE id=?')->execute([$categoryId]); $message = 'Category deleted.';
        }
    }
    $categories = jdm_video_categories($pdo);
    if (isset($_GET['edit_category'])) {
        foreach ($categories as $category) if ((int)$category['id'] === (int)$_GET['edit_category']) { $categoryEditing = $category; break; }
    }
    if (isset($_GET['edit'])) { $stmt = $pdo->prepare('SELECT * FROM videos WHERE id=?'); $stmt->execute([(int)$_GET['edit']]); $editing = $stmt->fetch() ?: null; }
    $search = trim((string)($_GET['q'] ?? '')); $page = max(1, (int)($_GET['page'] ?? 1));
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM videos WHERE title LIKE ?'); $countStmt->execute(['%' . $search . '%']); $total = (int)$countStmt->fetchColumn();
    $stmt = $pdo->prepare('SELECT v.*,c.name category_name FROM videos v JOIN video_categories c ON c.id=v.category_id WHERE v.title LIKE ? ORDER BY v.created_at DESC,v.id DESC LIMIT ? OFFSET ?');
    $stmt->execute(['%' . $search . '%',$perPage,($page-1)*$perPage]); $videos = $stmt->fetchAll();
    $stats = $pdo->query('SELECT COUNT(*) total, SUM(is_published=1) published, SUM(is_published=0) drafts, SUM(is_featured=1) featured, COALESCE(SUM(view_count),0) views FROM videos')->fetch();
} catch (Throwable $e) {
    if ($e instanceof RuntimeException) $error = $e->getMessage();
    else { error_log('JDM video administration: ' . $e->getMessage()); $error = 'Unable to load video management. Confirm the video library migration has been applied.'; }
    $categories = $categories ?? []; $videos = $videos ?? []; $stats = $stats ?? ['total'=>0,'published'=>0,'drafts'=>0,'featured'=>0,'views'=>0]; $total = $total ?? 0;
}
function vae($value): string { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Video Management | JDM Kenya</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.3/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap-icons/1.10.5/font/bootstrap-icons.min.css" rel="stylesheet"><link rel="stylesheet" href="<?= vae($base) ?>/assets/css/style_dashboard.css"></head>
<body><main class="container py-4 py-lg-5"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4"><div><h1 class="h3 mb-1">Video management</h1><p class="text-muted mb-0">Manage YouTube videos published on JDM Kenya.</p></div><div class="d-flex gap-2"><a class="btn btn-outline-secondary" href="<?= vae($base) ?>/admin_dashboard.php"><i class="bi bi-arrow-left"></i> Dashboard</a><a class="btn btn-outline-primary" href="<?= vae($base) ?>/videos" target="_blank" rel="noopener">Public library</a></div></div>
<?php if ($message): ?><div class="alert alert-success"><?= vae($message) ?></div><?php endif; ?><?php if ($error): ?><div class="alert alert-danger"><?= vae($error) ?></div><?php endif; ?>
<div class="row g-3 mb-4"><?php foreach (['total'=>'Videos','published'=>'Published','drafts'=>'Unpublished','featured'=>'Featured','views'=>'JDM page views'] as $key=>$label): ?><div class="col-6 col-lg"><div class="card h-100"><div class="card-body"><div class="small text-muted"><?= vae($label) ?></div><div class="fs-4 fw-bold"><?= number_format((int)$stats[$key]) ?></div></div></div></div><?php endforeach; ?></div>
<div class="row g-4"><div class="col-lg-5"><section class="card"><div class="card-header fw-semibold"><?= $editing ? 'Edit video' : 'Add a YouTube video' ?></div><div class="card-body"><form method="post" action="<?= vae($base) ?>/video-admin<?= $editing ? '?edit='.(int)$editing['id'] : '' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="save_video"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
<label class="form-label" for="title">Title</label><input class="form-control mb-3" id="title" name="title" maxlength="200" required value="<?= vae($editing['title'] ?? '') ?>">
<label class="form-label" for="youtube_url">YouTube URL</label><input class="form-control mb-3" id="youtube_url" name="youtube_url" type="url" maxlength="500" required placeholder="https://www.youtube.com/watch?v=…" value="<?= vae($editing['youtube_url'] ?? '') ?>"><img id="thumbnail-preview" class="img-fluid rounded mb-3" style="max-width:320px;aspect-ratio:16/9;object-fit:cover" alt="YouTube thumbnail preview"<?= !empty($editing['youtube_id']) ? ' src="'.vae(jdm_video_thumbnail($editing['youtube_id'])).'"' : ' hidden' ?> onerror="this.onerror=null;this.src='<?= vae($base) ?>/images/jdm_logo.png'"><div class="ratio ratio-16x9 bg-light rounded mb-3" id="video-preview-wrap"<?= !empty($editing['youtube_id']) ? '' : ' hidden' ?>><iframe id="video-preview" title="YouTube video preview" src="<?= !empty($editing['youtube_id']) ? 'https://www.youtube-nocookie.com/embed/'.vae($editing['youtube_id']) : '' ?>" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>
<label class="form-label" for="category_id">Category</label><select class="form-select mb-3" id="category_id" name="category_id" required><option value="">Choose category</option><?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)($editing['category_id'] ?? 0)===(int)$c['id']?' selected':'' ?>><?= vae($c['name']) ?></option><?php endforeach; ?></select>
<label class="form-label" for="description">Description</label><textarea class="form-control mb-3" id="description" name="description" rows="4" maxlength="10000"><?= vae($editing['description'] ?? '') ?></textarea><div class="form-check mb-2"><input class="form-check-input" id="is_published" name="is_published" type="checkbox"<?= !empty($editing['is_published'])?' checked':'' ?>><label class="form-check-label" for="is_published">Publish now</label></div><div class="form-check mb-3"><input class="form-check-input" id="is_featured" name="is_featured" type="checkbox"<?= !empty($editing['is_featured'])?' checked':'' ?>><label class="form-check-label" for="is_featured">Feature on homepage</label></div><button class="btn btn-primary" type="submit"><?= $editing?'Save changes':'Add video' ?></button><?php if ($editing): ?> <a class="btn btn-outline-secondary" href="<?= vae($base) ?>/video-admin">Cancel</a><?php endif; ?></form></div></section>
<section class="card mt-4" id="categories"><div class="card-header fw-semibold">Video categories</div><div class="card-body"><form method="post" class="d-flex flex-wrap gap-2 mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="save_category"><input type="hidden" name="category_id" value="<?= (int)($categoryEditing['id'] ?? 0) ?>"><input class="form-control" name="name" maxlength="100" required aria-label="Category name" placeholder="Category name" value="<?= vae($categoryEditing['name'] ?? '') ?>"><input class="form-control" name="description" maxlength="500" aria-label="Optional category description" placeholder="Optional description" value="<?= vae($categoryEditing['description'] ?? '') ?>"><button class="btn btn-outline-primary"><?= $categoryEditing ? 'Save category' : 'Add category' ?></button><?php if ($categoryEditing): ?><a class="btn btn-outline-secondary" href="<?= vae($base) ?>/video-admin#categories">Cancel</a><?php endif; ?></form><div class="d-flex flex-wrap gap-2"><?php foreach ($categories as $c): ?><span class="btn btn-sm btn-light border"><?= vae($c['name']) ?> <a class="ms-1" href="?edit_category=<?= (int)$c['id'] ?>#categories" aria-label="Edit <?= vae($c['name']) ?>">Edit</a> <form class="d-inline" method="post" onsubmit="return confirm('Delete this category? Categories with videos cannot be deleted.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="category_id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-link text-danger p-0" title="Delete <?= vae($c['name']) ?>">×</button></form></span><?php endforeach; ?></div></div></section></div>
<div class="col-lg-7"><section class="card"><div class="card-header d-flex flex-wrap justify-content-between gap-2 align-items-center"><strong>Videos (<?= number_format($total) ?>)</strong><form class="d-flex gap-2" method="get"><input class="form-control form-control-sm" name="q" value="<?= vae($search) ?>" placeholder="Search titles" aria-label="Search video titles"><button class="btn btn-sm btn-outline-primary">Search</button></form></div><div class="list-group list-group-flush"><?php if (!$videos): ?><div class="p-4 text-center text-muted">No videos found.</div><?php endif; ?><?php foreach ($videos as $v): ?><article class="list-group-item"><div class="d-flex gap-3"><img src="<?= vae(jdm_video_thumbnail($v['youtube_id'])) ?>" alt="" loading="lazy" width="128" height="72" style="object-fit:cover" onerror="this.onerror=null;this.src='<?= vae($base) ?>/images/jdm_logo.png'"><div class="flex-grow-1 min-w-0"><div class="fw-semibold"><?= vae($v['title']) ?></div><div class="small text-muted"><?= vae($v['category_name']) ?> · <?= $v['is_published']?'Published':'Unpublished' ?><?= $v['is_featured']?' · Featured':'' ?> · <?= number_format((int)$v['view_count']) ?> page views</div><div class="mt-2 d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="<?= vae($base) ?>/video-admin?edit=<?= (int)$v['id'] ?>">Edit</a><?php if ($v['is_published']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= vae(jdm_video_url($v['slug'])) ?>" target="_blank" rel="noopener">Preview</a><button class="btn btn-sm btn-outline-secondary copy-public-link" data-url="<?= vae(jdm_video_url($v['slug'])) ?>">Copy link</button><a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="https://wa.me/?text=<?= rawurlencode('Watch this video from JDM Kenya: '.$v['title'].' '.jdm_video_url($v['slug'])) ?>">WhatsApp</a><?php endif; ?><form method="post" onsubmit="return confirm('Delete this JDM video entry? The YouTube video will not be affected.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete_video"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></div></div></div></article><?php endforeach; ?></div><?php if ($total>$perPage): ?><div class="card-footer d-flex justify-content-between"><a class="btn btn-sm btn-outline-secondary <?= $page<=1?'disabled':'' ?>" href="?page=<?= max(1,$page-1) ?>&q=<?= rawurlencode($search) ?>">Previous</a><span class="small align-self-center">Page <?= $page ?> of <?= (int)ceil($total/$perPage) ?></span><a class="btn btn-sm btn-outline-secondary <?= $page>=(int)ceil($total/$perPage)?'disabled':'' ?>" href="?page=<?= $page+1 ?>&q=<?= rawurlencode($search) ?>">Next</a></div><?php endif; ?></section></div></div></main>
<script>document.getElementById('youtube_url').addEventListener('input',function(){const wrap=document.getElementById('video-preview-wrap'),frame=document.getElementById('video-preview'),thumb=document.getElementById('thumbnail-preview');try{const u=new URL(this.value),h=u.hostname.toLowerCase();let id='';if(['youtube.com','www.youtube.com','m.youtube.com'].includes(h)){if(u.pathname==='/watch')id=u.searchParams.get('v')||'';else id=(u.pathname.match(/^\/(?:shorts|embed|live)\/([\w-]{11})$/)||[])[1]||'';}else if(['youtu.be','www.youtu.be'].includes(h))id=u.pathname.slice(1);if(/^[\w-]{11}$/.test(id)){frame.src='https://www.youtube-nocookie.com/embed/'+id;wrap.hidden=false;thumb.src='https://i.ytimg.com/vi/'+encodeURIComponent(id)+'/hqdefault.jpg';thumb.hidden=false;}else{frame.src='about:blank';wrap.hidden=true;thumb.removeAttribute('src');thumb.hidden=true;}}catch(_){wrap.hidden=true;thumb.hidden=true;}});document.querySelectorAll('.copy-public-link').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.url);b.textContent='Copied';setTimeout(()=>b.textContent='Copy link',1800);}catch(_){window.prompt('Copy this link',b.dataset.url);}}));</script></body></html>
