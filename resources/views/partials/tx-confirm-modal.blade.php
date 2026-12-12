{{-- Modal konfirmasi transaksi (dipakai bersama daftar & detail transaksi staf). --}}
<div class="lm-confirm-modal" id="txConfirmModal" aria-hidden="true" hidden>
    <div class="lm-confirm-backdrop" data-tx-confirm-close></div>
    <div class="lm-confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="txConfirmTitle">
        <div class="lm-confirm-head">
            <div>
                <p class="lm-confirm-eyebrow">Konfirmasi tindakan</p>
                <h2 class="lm-confirm-title" id="txConfirmTitle">Konfirmasi</h2>
            </div>
            <button type="button" class="lm-confirm-close" data-tx-confirm-close aria-label="Tutup">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="lm-confirm-body">
            <p class="lm-confirm-message" id="txConfirmMessage"></p>
            <div class="lm-confirm-meta" id="txConfirmMeta">
                <div class="lm-confirm-meta-row"><span class="lm-confirm-meta-k">No. Transaksi</span><span class="lm-confirm-meta-v" id="txConfirmId">-</span></div>
                <div class="lm-confirm-meta-row"><span class="lm-confirm-meta-k">Pelanggan</span><span class="lm-confirm-meta-v" id="txConfirmCustomer">-</span></div>
                <div class="lm-confirm-meta-row"><span class="lm-confirm-meta-k">Total</span><span class="lm-confirm-meta-v" id="txConfirmTotal">-</span></div>
            </div>
            <div class="lm-confirm-reason-wrap" id="txConfirmReasonWrap" hidden>
                <label class="form-label lm-confirm-label" for="txConfirmReason">Alasan pembatalan <span class="text-danger">*</span></label>
                <textarea id="txConfirmReason" class="form-control lm-confirm-reason" rows="3" maxlength="255" placeholder="Tulis alasan pembatalan (min. 5 karakter)"></textarea>
                <div class="lm-confirm-error" id="txConfirmReasonError" role="alert" aria-live="polite"></div>
            </div>
        </div>
        <div class="lm-confirm-foot">
            <button type="button" class="btn btn-outline-secondary" data-tx-confirm-close>Batal</button>
            <button type="button" class="btn btn-primary" id="txConfirmSubmit">Ya, lanjutkan</button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                var modal = document.getElementById('txConfirmModal');
                if (!modal) return;

                var titleEl = document.getElementById('txConfirmTitle');
                var messageEl = document.getElementById('txConfirmMessage');
                var idEl = document.getElementById('txConfirmId');
                var customerEl = document.getElementById('txConfirmCustomer');
                var totalEl = document.getElementById('txConfirmTotal');
                var reasonWrap = document.getElementById('txConfirmReasonWrap');
                var reasonEl = document.getElementById('txConfirmReason');
                var reasonError = document.getElementById('txConfirmReasonError');
                var submitBtn = document.getElementById('txConfirmSubmit');
                var activeForm = null;
                var lastFocus = null;

                function openModal(form) {
                    activeForm = form;
                    lastFocus = document.activeElement;
                    var action = form.getAttribute('data-tx-action') || 'confirm';
                    var txId = form.getAttribute('data-tx-id') || '-';
                    var customer = form.getAttribute('data-tx-customer') || '-';
                    var total = form.getAttribute('data-tx-total') || '-';

                    idEl.textContent = '#' + txId;
                    customerEl.textContent = customer;
                    totalEl.textContent = total;
                    reasonEl.value = '';
                    reasonError.textContent = '';
                    reasonEl.classList.remove('is-invalid');

                    if (action === 'cancel') {
                        titleEl.textContent = 'Batalkan Pesanan';
                        messageEl.textContent = 'Pesanan akan dibatalkan dan stok dikembalikan. Tindakan ini tidak dapat dibatalkan.';
                        submitBtn.textContent = 'Batalkan Pesanan';
                        submitBtn.className = 'btn btn-danger';
                        reasonWrap.hidden = false;
                    } else if (action === 'complete') {
                        titleEl.textContent = 'Selesaikan Pesanan';
                        messageEl.textContent = 'Tandai pesanan ini sebagai selesai. Omzet akan dihitung setelah transaksi selesai.';
                        submitBtn.textContent = 'Ya, selesaikan';
                        submitBtn.className = 'btn btn-primary';
                        reasonWrap.hidden = true;
                    } else {
                        titleEl.textContent = 'Konfirmasi Pesanan';
                        messageEl.textContent = 'Pesanan akan dikonfirmasi dan masuk ke status diproses.';
                        submitBtn.textContent = 'Ya, konfirmasi';
                        submitBtn.className = 'btn btn-success';
                        reasonWrap.hidden = true;
                    }

                    modal.hidden = false;
                    modal.classList.add('is-open');
                    modal.setAttribute('aria-hidden', 'false');
                    document.body.classList.add('lm-modal-open');
                    window.setTimeout(function () {
                        if (action === 'cancel') {
                            reasonEl.focus();
                        } else {
                            submitBtn.focus();
                        }
                    }, 30);
                }

                function closeModal() {
                    modal.classList.remove('is-open');
                    modal.setAttribute('aria-hidden', 'true');
                    modal.hidden = true;
                    document.body.classList.remove('lm-modal-open');
                    activeForm = null;
                    if (lastFocus && typeof lastFocus.focus === 'function') {
                        lastFocus.focus();
                    }
                }

                document.addEventListener('click', function (event) {
                    var trigger = event.target.closest('[data-tx-confirm-trigger]');
                    if (trigger) {
                        event.preventDefault();
                        var form = trigger.closest('form[data-tx-confirm-form]');
                        if (form) openModal(form);
                        return;
                    }
                    if (event.target.closest('[data-tx-confirm-close]')) {
                        event.preventDefault();
                        closeModal();
                    }
                });

                submitBtn.addEventListener('click', function () {
                    if (!activeForm) return;
                    var action = activeForm.getAttribute('data-tx-action') || 'confirm';
                    if (action === 'cancel') {
                        var reason = (reasonEl.value || '').trim();
                        if (reason.length < 5) {
                            reasonError.textContent = 'Alasan pembatalan wajib diisi (minimal 5 karakter).';
                            reasonEl.classList.add('is-invalid');
                            reasonEl.focus();
                            return;
                        }
                        var hidden = activeForm.querySelector('input[name="cancel_reason"]');
                        if (!hidden) {
                            hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = 'cancel_reason';
                            activeForm.appendChild(hidden);
                        }
                        hidden.value = reason;
                    }
                    submitBtn.disabled = true;
                    activeForm.submit();
                });

                reasonEl.addEventListener('input', function () {
                    if ((reasonEl.value || '').trim().length >= 5) {
                        reasonError.textContent = '';
                        reasonEl.classList.remove('is-invalid');
                    }
                });

                document.addEventListener('keydown', function (event) {
                    if (!modal.classList.contains('is-open')) return;
                    if (event.key === 'Escape') {
                        event.preventDefault();
                        closeModal();
                    }
                });
            })();
        </script>
    @endpush
@endonce
