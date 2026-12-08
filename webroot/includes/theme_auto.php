<?php
/**
 * PDNS Console - System appearance (auto mode) support.
 *
 * When the appearance mode is "auto" (the default), the server renders
 * the light theme and this script swaps the theme stylesheet to the
 * dark theme whenever the visitor's system prefers dark - on load,
 * and live if the system setting changes while the page is open.
 * It also keeps a dark-mode class on <html> in sync (theme-system.css
 * keys dark-mode component fixes off it, complementing the
 * body.dark-mode class the server renders for explicit dark mode).
 * Emitted right after the theme <link id="theme-stylesheet"> in the
 * page head. In explicit light/dark modes nothing is emitted.
 */
if (isset($settings) && $settings->getThemeMode() === 'auto'):
?>
<script>
(function () {
    var link = document.getElementById('theme-stylesheet');
    if (!link || !window.matchMedia) return;
    var darkUrl = <?php echo json_encode($settings->getThemeUrl('darkly')); ?>;
    var lightUrl = <?php echo json_encode($settings->getThemeUrl('spacelab')); ?>;
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    function apply() {
        document.documentElement.classList.toggle('dark-mode', mq.matches);
        var url = mq.matches ? darkUrl : lightUrl;
        if (link.getAttribute('href') !== url) link.setAttribute('href', url);
        link.setAttribute('data-theme', mq.matches ? 'darkly' : 'spacelab');
    }
    apply();
    if (mq.addEventListener) mq.addEventListener('change', apply);
    else if (mq.addListener) mq.addListener(apply);
})();
</script>
<?php endif; ?>
