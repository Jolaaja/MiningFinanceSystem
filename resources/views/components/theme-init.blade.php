<script>
    (() => {
        try {
            document.documentElement.dataset.theme = localStorage.getItem('nkm-finance-theme') === 'dark' ? 'dark' : 'light';
        } catch (error) {
            document.documentElement.dataset.theme = 'light';
            console.warn('Preferensi tema tidak dapat dibaca dari penyimpanan browser.', error);
        }
    })();
</script>