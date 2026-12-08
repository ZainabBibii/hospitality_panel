<footer class="app-footer">

    <div class="float-end d-none d-sm-inline">
        <?= htmlspecialchars($settings['business_tagline'] ?? '') ?>
    </div>

    <strong>
        &copy; <?= date('Y') ?> <?= htmlspecialchars($settings['business_name'] ?? 'Company') ?>
    </strong>

    Powered By
    <strong>
        <strong>&copy; Edric Tech</strong> 
    </strong>

    All rights reserved.

</footer>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const toggleBtn = document.querySelector('[data-lte-toggle="sidebar"]');
    const body = document.body;

    if (toggleBtn) {
        toggleBtn.addEventListener("click", function (e) {
            e.preventDefault();

            if (window.innerWidth < 992) {
                body.classList.toggle("sidebar-open");
            } else {
                body.classList.toggle("sidebar-collapse");
            }
        });
    }

});
</script>

</body>

</html>