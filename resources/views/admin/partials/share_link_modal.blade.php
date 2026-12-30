<div class="modal fade" id="adminShareLinkModal" tabindex="-1" aria-labelledby="adminShareLinkModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h2 class="modal-title h6 fw-bold mb-0" id="adminShareLinkModalTitle">Share Link</h2>
                    <div class="small text-muted" id="adminShareItemTitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label for="adminShareUrlInput" class="form-label small fw-semibold text-secondary mb-1">Storefront Link</label>
                <div class="input-group mb-3">
                    <input type="text" class="form-control form-control-sm bg-light" id="adminShareUrlInput" readonly>
                    <button type="button" class="btn btn-sm btn-dark fw-medium px-3" id="adminShareCopyBtn">
                        <i class="fas fa-copy me-1"></i> Copy
                    </button>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="#" id="adminShareWhatsAppBtn" target="_blank" rel="noopener" class="btn btn-sm btn-success fw-medium flex-grow-1">
                        <i class="fab fa-whatsapp me-1"></i> Share on WhatsApp
                    </a>
                    <a href="#" id="adminShareOpenBtn" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary fw-medium">
                        <i class="fas fa-external-link-alt me-1"></i> Open
                    </a>
                    <button type="button" id="adminShareNativeBtn" class="btn btn-sm btn-outline-primary fw-medium d-none">
                        <i class="fas fa-share-alt me-1"></i> More
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        const modalEl = document.getElementById('adminShareLinkModal');
        if (!modalEl) return;

        const titleEl = document.getElementById('adminShareLinkModalTitle');
        const itemTitleEl = document.getElementById('adminShareItemTitle');
        const urlInput = document.getElementById('adminShareUrlInput');
        const copyBtn = document.getElementById('adminShareCopyBtn');
        const whatsappBtn = document.getElementById('adminShareWhatsAppBtn');
        const openBtn = document.getElementById('adminShareOpenBtn');
        const nativeBtn = document.getElementById('adminShareNativeBtn');

        let currentShareData = { title: '', url: '' };
        if (navigator.share) {
            nativeBtn.classList.remove('d-none');
        }

        function resetCopyButton() {
            copyBtn.innerHTML = '<i class="fas fa-copy me-1"></i> Copy';
            copyBtn.classList.remove('btn-success');
            copyBtn.classList.add('btn-dark');
        }

        document.addEventListener('click', (e) => {
            const trigger = e.target.closest('.admin-share-btn');
            if (!trigger) return;

            e.preventDefault();
            e.stopPropagation();

            const url = trigger.dataset.shareUrl || '';
            const title = trigger.dataset.shareTitle || '';
            const type = trigger.dataset.shareType || 'Item';
            if (!url) return;

            currentShareData = { title, url };
            titleEl.textContent = `Share ${type}`;
            itemTitleEl.textContent = title;
            urlInput.value = url;
            whatsappBtn.href = `https://wa.me/?text=${encodeURIComponent(`${title}\n${url}`)}`;
            openBtn.href = url;
            resetCopyButton();

            if (window.bootstrap && window.bootstrap.Modal) {
                const instance = window.bootstrap.Modal.getInstance(modalEl) || new window.bootstrap.Modal(modalEl);
                instance.show();
            }
        }, true);

        copyBtn.addEventListener('click', async () => {
            const url = urlInput.value;
            if (!url) return;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(url);
                } else {
                    urlInput.select();
                    document.execCommand('copy');
                }
                copyBtn.innerHTML = '<i class="fas fa-check me-1"></i> Copied!';
                copyBtn.classList.remove('btn-dark');
                copyBtn.classList.add('btn-success');
                setTimeout(resetCopyButton, 2000);
            } catch (err) {
                urlInput.select();
            }
        });

        nativeBtn.addEventListener('click', async () => {
            if (!navigator.share || !currentShareData.url) return;
            try {
                await navigator.share({
                    title: currentShareData.title,
                    url: currentShareData.url,
                });
            } catch (err) {
                // User cancelled share sheet
            }
        });
    })();
</script>
@endpush
