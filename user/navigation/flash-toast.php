<?php
// user/navigation/flash-toast.php
// Shows a one-time message saved in $_SESSION['nh_flash'] (e.g. "item sold out"),
// then removes it so it appears only once. Include it once in the navbar (top.php).
if (!empty($_SESSION['nh_flash'])):
    $nhFlash = $_SESSION['nh_flash'];
    unset($_SESSION['nh_flash']);
    $nhFlashWarn = ($nhFlash['type'] ?? '') === 'warning';
?>
<div id="nh-flash" role="status"
    style="position:fixed;left:50%;top:20px;transform:translateX(-50%);z-index:9999;max-width:calc(100% - 32px);width:460px;
           display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border-radius:12px;background:#fff;
           border:1px solid <?= $nhFlashWarn ? '#fcd34d' : '#e5e7eb' ?>;box-shadow:0 12px 30px rgba(0,0,0,.15);
           font-size:14px;line-height:1.45;color:#111827;transition:opacity .3s">
    <i class="fa-solid <?= $nhFlashWarn ? 'fa-triangle-exclamation' : 'fa-circle-info' ?>"
        style="color:<?= $nhFlashWarn ? '#d97706' : '#6b7280' ?>;margin-top:2px"></i>
    <span style="flex:1"><?= htmlspecialchars($nhFlash['msg'] ?? '') ?></span>
    <button type="button" aria-label="Close" onclick="this.parentElement.remove()"
        style="border:0;background:none;color:#9ca3af;cursor:pointer;font-size:16px;line-height:1">&times;</button>
</div>
<script>
    setTimeout(() => { const f = document.getElementById('nh-flash'); if (f) { f.style.opacity = '0'; setTimeout(() => f.remove(), 300); } }, 8000);
</script>
<?php endif; ?>