<?php
require dirname(__DIR__).'/app/admin_init.php'; $error=''; $edit=null;
if (is_post()) {
    check_csrf();
    try {
        $id=(int)input('id'); $action=input('action');
        if (!in_array($action,['save','delete'],true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        db()->beginTransaction();
        if ($id>0 && !one('SELECT id FROM web_posts WHERE id=? FOR UPDATE',[$id])) throw new InvalidArgumentException('Thông báo không còn tồn tại.');
        if ($action==='delete') {
            if ($id<=0) throw new InvalidArgumentException('Chưa chọn thông báo.');
            query('DELETE FROM web_posts WHERE id=?',[$id]); audit('post_delete',(string)$id);
        } else {
            $title=validated_text('title',180); $content=validated_text('content',20000); $published=input('published')==='1'?1:0; $pinned=input('pinned')==='1'?1:0;
            if ($id>0) query('UPDATE web_posts SET title=?,content=?,published=?,pinned=?,updated_at=NOW() WHERE id=?',[$title,$content,$published,$pinned,$id]);
            else { query('INSERT INTO web_posts (title,content,published,pinned,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())',[$title,$content,$published,$pinned]); $id=(int)db()->lastInsertId(); }
            audit('post_save',(string)$id,['title'=>$title,'published'=>$published,'pinned'=>$pinned]);
        }
        db()->commit(); flash($action==='delete'?'Đã xóa thông báo.':'Đã lưu thông báo.'); redirect('admin/posts.php');
    } catch (InvalidArgumentException $e) { if (db()->inTransaction()) db()->rollBack(); $error=$e->getMessage(); $edit=['id'=>input('id'),'title'=>input('title'),'content'=>input('content'),'published'=>input('published')==='1','pinned'=>input('pinned')==='1']; }
}
$editId=(int)($_GET['edit']??0); if (!$edit && $editId>0) $edit=one('SELECT * FROM web_posts WHERE id=?',[$editId]);
$edit=$edit??['id'=>0,'title'=>'','content'=>'','published'=>1,'pinned'=>0];
$page=max(1,(int)($_GET['page']??1)); $total=(int)query('SELECT COUNT(*) FROM web_posts')->fetchColumn(); $last=max(1,(int)ceil($total/20)); $page=min($page,$last); $offset=($page-1)*20;
$posts=query('SELECT id,title,published,pinned,updated_at FROM web_posts ORDER BY id DESC LIMIT 20 OFFSET '.$offset)->fetchAll();
$pageTitle='Thông báo'; $pageDescription='Đăng bài và ghim nội dung trên Bảng Thông Tin.'; $adminPage='posts.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<section class="panel"><h2><?= $edit['id']?'Sửa thông báo #'.(int)$edit['id']:'Tạo thông báo mới' ?></h2><p class="section-note">Nội dung văn bản thuần; các dấu xuống dòng được giữ nguyên.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><label class="field"><span>Tiêu đề</span><input name="title" maxlength="180" required value="<?= h($edit['title']) ?>"></label><label class="field"><span>Nội dung</span><textarea name="content" maxlength="20000" required rows="7"><?= h($edit['content']) ?></textarea></label><div class="actions"><label class="check"><input type="checkbox" name="published" value="1" <?= $edit['published']?'checked':'' ?>> Hiện trên website</label><label class="check"><input type="checkbox" name="pinned" value="1" <?= $edit['pinned']?'checked':'' ?>> Ghim đầu danh sách</label></div><button type="submit">Lưu thông báo</button> <?php if ($edit['id']): ?><a class="btn secondary" href="<?= h(url('admin/posts.php')) ?>">Tạo bài mới</a><?php endif; ?></form></section>
<section class="panel"><h2>Tất cả thông báo</h2><div class="table-wrap"><table><thead><tr><th>Tiêu đề</th><th>Trạng thái</th><th>Cập nhật</th><th>Thao tác</th></tr></thead><tbody><?php foreach ($posts as $post): ?><tr><td><?= h($post['title']) ?> <?= $post['pinned']?'· Ghim':'' ?></td><td><span class="tag <?= $post['published']?'ok':'' ?>"><?= $post['published']?'Đang hiện':'Bản nháp' ?></span></td><td><?= h($post['updated_at']) ?></td><td><div class="table-actions"><a class="btn small secondary" href="<?= h(url('admin/posts.php?edit='.$post['id'])) ?>">Sửa</a><form method="post" data-confirm="Xóa thông báo này?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$post['id'] ?>"><button class="btn danger" type="submit">Xóa</button></form></div></td></tr><?php endforeach; ?><?php if (!$posts): ?><tr><td colspan="4" class="empty">Chưa có thông báo.</td></tr><?php endif; ?></tbody></table></div><div class="pagination"><?php if ($page>1): ?><a class="btn small secondary" href="<?= h(url('admin/posts.php?page='.($page-1))) ?>">← Trước</a><?php endif; ?><span class="muted">Trang <?= $page ?>/<?= $last ?></span><?php if ($page<$last): ?><a class="btn small secondary" href="<?= h(url('admin/posts.php?page='.($page+1))) ?>">Sau →</a><?php endif; ?></div></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
