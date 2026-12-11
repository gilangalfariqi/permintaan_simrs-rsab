@extends('template.layout_admin')

@section('custom_css')
<style>
    .serenic-json { max-height: 360px; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; font-size: 12px; }
</style>
@endsection

@section('content')
<ul class="nav nav-tabs mb-5" role="tablist">
   <li class="nav-item" role="presentation">
      <button class="nav-link active" id="serenic-monitoring-tab" data-bs-toggle="tab" data-bs-target="#serenic-monitoring-pane" type="button" role="tab" aria-controls="serenic-monitoring-pane" aria-selected="true">Monitoring Pengiriman</button>
   </li>
   <li class="nav-item" role="presentation">
      <button class="nav-link" id="serenic-unsent-tab" data-bs-toggle="tab" data-bs-target="#serenic-unsent-pane" type="button" role="tab" aria-controls="serenic-unsent-pane" aria-selected="false">Encounter Belum Terkirim</button>
   </li>
</ul>
<div class="tab-content">
<div class="tab-pane fade show active" id="serenic-monitoring-pane" role="tabpanel" aria-labelledby="serenic-monitoring-tab">
<div class="card card-bordered mb-10">
   <div class="card-header">
      <div class="card-title">
         <h3 class="card-label">Monitoring Pengiriman Serenic</h3>
      </div>
   </div>
   <div class="card-body">
      <div
         class="d-flex flex-wrap gap-2 mb-7"
         aria-label="Aksi pengiriman Serenic"
      >
         <button
            type="button"
            class="btn btn-light-primary serenic-send"
            data-action="prerequisites"
         >
            Kirim prerequisites
         </button>
         <button
            type="button"
            class="btn btn-light-primary serenic-send"
            data-action="new-ecounter"
         >
            Kirim Encounter
         </button>
         <button
            type="button"
            class="btn btn-light-primary serenic-send"
            data-action="completed-ecounter"
         >
            Kirim Completed Encounter
         </button>
      </div>
      <div id="serenic-send-result" class="alert d-none mb-7" role="status" aria-live="polite">
         <div id="serenic-send-message" class="fw-semibold"></div>
         <pre id="serenic-send-body" class="serenic-json mb-0 mt-3 d-none"></pre>
      </div>
      <form id="serenic-filter" class="row g-3 align-items-end mb-7">
         <div class="col-sm-6 col-md-3">
            <label for="start-date" class="form-label">Tanggal awal</label
            ><input
               id="start-date"
               type="date"
               class="form-control"
               value="{{ now()->subDays(1)->toDateString() }}"
               required
            />
         </div>
         <div class="col-sm-6 col-md-3">
            <label for="end-date" class="form-label">Tanggal akhir</label
            ><input
               id="end-date"
               type="date"
               class="form-control"
               value="{{ now()->toDateString() }}"
               required
            />
         </div>
         <div class="col-auto">
            <button type="submit" class="btn btn-primary">Tampilkan</button>
         </div>
      </form>
      <div
         id="serenic-error"
         class="alert alert-danger d-none"
         role="alert"
      ></div>
      <div class="table-responsive">
         <table
            class="table table-row-dashed table-row-gray-300 align-middle gy-4"
         >
            <thead>
               <tr class="fw-bold text-gray-700">
                  <th>Nama Service</th>
                  <th>Tanggal Kirim</th>
                  <th class="text-end">Jumlah Data Dikirim</th>
                  <th class="text-end">Total Error</th>
                  <th class="text-end">Total Unknown</th>
                  <th class="text-end">Total Success</th>
                  <th class="text-end">Detail</th>
               </tr>
            </thead>
            <tbody id="tbody_monitoring">
               <tr>
                  <td colspan="7" class="text-center text-muted py-8">
                     Memuat data...
                  </td>
               </tr>
            </tbody>
         </table>
      </div>
      <div class="d-flex justify-content-between align-items-center mt-4">
         <span id="serenic-summary-page" class="text-muted fs-7"></span>
         <div class="d-flex gap-2">
            <button
               type="button"
               id="serenic-summary-prev"
               class="btn btn-light btn-sm"
               disabled
            >
               Sebelumnya
            </button>
            <button
               type="button"
               id="serenic-summary-next"
               class="btn btn-light btn-sm"
               disabled
            >
               Berikutnya
            </button>
         </div>
      </div>
   </div>
</div>
</div>
<div
   class="tab-pane fade"
   id="serenic-unsent-pane"
   role="tabpanel"
   aria-labelledby="serenic-unsent-tab"
>
   <div class="card card-bordered mb-10">
      <div class="card-header">
         <div class="card-title">
            <h3 class="card-label">Encounter Belum Terkirim</h3>
         </div>
      </div>
      <div class="card-body">
         <p class="text-muted">
            Registrasi pasien kelompok 2 yang belum memiliki data di
            store_encounter.
         </p>
         <form id="serenic-unsent-filter" class="row g-3 align-items-end mb-7">
            <div class="col-sm-6 col-md-3">
               <label for="unsent-start-date" class="form-label"
                  >Tanggal awal</label
               >
               <input
                  id="unsent-start-date"
                  type="date"
                  class="form-control"
                  value="{{ now()->subDays(1)->toDateString() }}"
                  required
               />
            </div>
            <div class="col-sm-6 col-md-3">
               <label for="unsent-end-date" class="form-label"
                  >Tanggal akhir</label
               >
               <input
                  id="unsent-end-date"
                  type="date"
                  class="form-control"
                  value="{{ now()->toDateString() }}"
                  required
               />
            </div>
            <div class="col-sm-6 col-md-4">
               <label for="unsent-search" class="form-label">Cari encounter</label>
               <input
                  id="unsent-search"
                  type="search"
                  class="form-control"
                  placeholder="No. registrasi, No. rekam, atau No. SEP"
                  maxlength="100"
               />
            </div>
            <div class="col-auto">
               <button type="submit" class="btn btn-primary">Cari / Cek Data</button>
            </div>
         </form>
         <div
            id="serenic-unsent-error"
            class="alert alert-danger d-none"
            role="alert"
         ></div>
         <div
            id="serenic-post-result"
            class="alert d-none mb-5"
            role="status"
            aria-live="polite"
         >
            <div id="serenic-post-message" class="fw-semibold"></div>
            <pre
               id="serenic-post-body"
               class="serenic-json mb-0 mt-3 d-none"
            ></pre>
         </div>
         <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
            <button
               type="button"
               id="serenic-post-selected"
               class="btn btn-light-primary"
               disabled
            >
               Kirim Encounter Terpilih
            </button>
            <span id="serenic-selected-count" class="text-muted fs-7"
               >0 registrasi dipilih</span
            >
         </div>
         <div class="table-responsive">
            <table
               class="table table-row-dashed table-row-gray-300 align-middle gy-4"
            >
               <thead>
                  <tr class="fw-bold text-gray-700">
                     <th>
                        <input
                           type="checkbox"
                           id="serenic-select-all"
                           class="form-check-input"
                           aria-label="Pilih semua registrasi yang memiliki No. SEP"
                           disabled
                        />
                     </th>
                     <th>Tanggal Registrasi</th>
                     <th>No. Registrasi</th>
                     <th>No. Rekam</th>
                     <th>Kelompok Pasien</th>
                     <th>No. SEP</th>
                     <th>Status</th>
                     <th>Aksi</th>
                  </tr>
               </thead>
               <tbody id="tbody-unsent">
                  <tr>
                     <td colspan="8" class="text-center text-muted py-8">
                        Klik Cek Data untuk memuat encounter.
                     </td>
                  </tr>
               </tbody>
            </table>
         </div>
         <div class="d-flex justify-content-between align-items-center mt-4">
            <span id="serenic-unsent-page" class="text-muted fs-7"></span>
            <div class="d-flex gap-2">
               <button
                  type="button"
                  id="serenic-unsent-prev"
                  class="btn btn-light btn-sm"
                  disabled
               >
                  Sebelumnya
               </button>
               <button
                  type="button"
                  id="serenic-unsent-next"
                  class="btn btn-light btn-sm"
                  disabled
               >
                  Berikutnya
               </button>
            </div>
         </div>
      </div>
   </div>
</div>

</div>

<div
   class="modal fade"
   id="serenic-detail-modal"
   tabindex="-1"
   aria-labelledby="serenic-detail-title"
   aria-hidden="true"
>
   <div class="modal-dialog modal-xl modal-dialog-scrollable">
      <div class="modal-content">
         <div class="modal-header">
            <div>
               <h3 class="modal-title" id="serenic-detail-title">
                  Detail JSON Payload
               </h3>
               <div
                  id="serenic-detail-subtitle"
                  class="text-muted fs-7 mt-1"
               ></div>
            </div>
            <button
               type="button"
               class="btn-close"
               data-bs-dismiss="modal"
               aria-label="Tutup"
            ></button>
         </div>
         <div class="modal-body">
            <form id="serenic-detail-filter" class="d-flex flex-wrap align-items-end gap-2 mb-5">
               <div class="flex-grow-1">
                  <label for="serenic-detail-search" class="form-label">Cari pasien atau registrasi</label>
                  <input
                     id="serenic-detail-search"
                     type="search"
                     class="form-control"
                     placeholder="No. RM atau No. Registrasi"
                     maxlength="100"
                  />
               </div>
               <button type="submit" class="btn btn-primary">Cari</button>
            </form>
            <div
               id="serenic-detail-error"
               class="alert alert-danger d-none"
               role="alert"
            ></div>
            <div id="serenic-detail-list" aria-live="polite"></div>
         </div>
         <div class="modal-footer justify-content-between">
            <span id="serenic-page-label" class="text-muted fs-7"></span>
            <div class="d-flex gap-2">
               <button
                  type="button"
                  id="serenic-prev"
                  class="btn btn-light btn-sm"
                  disabled
               >
                  Sebelumnya
               </button>
               <button
                  type="button"
                  id="serenic-next"
                  class="btn btn-light btn-sm"
                  disabled
               >
                  Berikutnya
               </button>
               <button
                  type="button"
                  class="btn btn-primary btn-sm"
                  data-bs-dismiss="modal"
               >
                  Tutup
               </button>
            </div>
         </div>
      </div>
   </div>
</div>

@endsection

@section('custom_js')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const routes = {
            summary: `/admin/data_serenic`,
            detail: `/admin/detail_serenic`,
            unsent: `/admin/serenic/unsent-encounters`,
            postEncounter: `/admin/serenic/post-encounter`,
            updateEncounter: `/admin/serenic/update-encounter`,
            send: `/admin/serenic/send`,
        };
        const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
        const rows = document.getElementById('tbody_monitoring');
        const sendButtons = [...document.querySelectorAll('.serenic-send')];
        const sendResult = document.getElementById('serenic-send-result');
        const sendMessage = document.getElementById('serenic-send-message');
        const sendBody = document.getElementById('serenic-send-body');
        const error = document.getElementById('serenic-error');
        const summaryPageLabel = document.getElementById('serenic-summary-page');
        const summaryPrev = document.getElementById('serenic-summary-prev');
        const summaryNext = document.getElementById('serenic-summary-next');
        const modalElement = document.getElementById('serenic-detail-modal');
        const modal = new bootstrap.Modal(modalElement);
        const list = document.getElementById('serenic-detail-list');
        const detailSearch = document.getElementById('serenic-detail-search');
        const detailError = document.getElementById('serenic-detail-error');
        const pageLabel = document.getElementById('serenic-page-label');
        const prev = document.getElementById('serenic-prev');
        const next = document.getElementById('serenic-next');
        let selected = null, page = 1, requestId = 0;
        let detailUpdateBusy = false;
        let summaryPage = 1, summaryRequestId = 0;
        const unsentRows = document.getElementById('tbody-unsent');
        const unsentError = document.getElementById('serenic-unsent-error');
        const unsentPageLabel = document.getElementById('serenic-unsent-page');
        const unsentPrev = document.getElementById('serenic-unsent-prev');
        const unsentNext = document.getElementById('serenic-unsent-next');
        const selectAll = document.getElementById('serenic-select-all');
        const postSelected = document.getElementById('serenic-post-selected');
        const selectedCount = document.getElementById('serenic-selected-count');
        const postResult = document.getElementById('serenic-post-result');
        const postMessage = document.getElementById('serenic-post-message');
        const postBody = document.getElementById('serenic-post-body');
        let unsentPage = 1, unsentRequestId = 0, unsentLoaded = false;
        let postBusy = false;

        async function requestJson(url, { params, method = 'GET', body } = {}) {
            const query = params ? `?${new URLSearchParams(params)}` : '';
            const headers = { Accept: 'application/json' };
            if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrfToken;
            if (body !== undefined) headers['Content-Type'] = 'application/json';

            const response = await fetch(`${url}${query}`, {
                method,
                headers,
                ...(body !== undefined ? { body: JSON.stringify(body) } : {}),
            });
            return { response, result: await response.json() };
        }

        function showMessageRow(tbody, message, colspan) {
            tbody.replaceChildren();
            const cell = tbody.insertRow().insertCell();
            cell.colSpan = colspan;
            cell.className = 'text-center text-muted py-8';
            cell.textContent = message;
        }

        function updatePager(label, previous, next, result, currentPage, itemLabel) {
            label.textContent = `Halaman ${result.page} • ${result.data.length} ${itemLabel} ditampilkan`;
            previous.disabled = currentPage === 1;
            next.disabled = !result.has_more;
        }

        function eligibleChecks() {
            return [...unsentRows.querySelectorAll('.serenic-encounter-check')];
        }

        function updateSelection() {
            const checks = eligibleChecks();
            const checked = checks.filter(input => input.checked);
            selectedCount.textContent = `${checked.length} registrasi dipilih`;
            postSelected.disabled = postBusy || checked.length === 0;
            selectAll.disabled = postBusy || checks.length === 0;
            selectAll.checked = checks.length > 0 && checked.length === checks.length;
            selectAll.indeterminate = checked.length > 0 && checked.length < checks.length;
        }

        async function postEncounter(registrations) {
            if (postBusy || !registrations.length) return;
            const description = registrations.length === 1 ? `registrasi ${registrations[0]}` : `${registrations.length} registrasi terpilih`;
            if (!confirm(`Apakah Anda yakin ingin mengirim encounter untuk ${description}?`)) return;

            postBusy = true;
            updateSelection();
            unsentRows.querySelectorAll('.serenic-post-row').forEach(button => button.disabled = true);
            postResult.className = 'alert alert-info mb-5';
            postMessage.textContent = `Mengirim encounter untuk ${description}...`;
            postBody.textContent = '';
            postBody.classList.add('d-none');

            try {
                const { response, result } = await requestJson(routes.postEncounter, {
                    method: 'POST', body: { noregistrasi: registrations },
                });
                if (result.body) {
                    postBody.textContent = result.body;
                    postBody.classList.remove('d-none');
                }
                if (!response.ok || !result.success) {
                    const invalid = result.invalid_registrations?.length ? ` (${result.invalid_registrations.join(', ')})` : '';
                    throw new Error((result.message || `HTTP ${result.status_code ?? response.status}`) + invalid);
                }
                postResult.className = 'alert alert-success mb-5';
                postMessage.textContent = `Permintaan encounter untuk ${description} diproses (HTTP ${result.status_code}).`;
                loadUnsent(unsentPage);
            } catch (exception) {
                postResult.className = 'alert alert-danger mb-5';
                postMessage.textContent = `Gagal mengirim encounter: ${exception.message}`;
            } finally {
                postBusy = false;
                unsentRows.querySelectorAll('.serenic-post-row').forEach(button => button.disabled = false);
                updateSelection();
            }
        }

        selectAll.addEventListener('change', () => {
            eligibleChecks().forEach(input => input.checked = selectAll.checked);
            updateSelection();
        });
        postSelected.addEventListener('click', () => postEncounter(eligibleChecks().filter(input => input.checked).map(input => input.value)));

        function unsentMessageRow(message) {
            showMessageRow(unsentRows, message, 8);
            updateSelection();
        }

        async function loadUnsent(targetPage = 1) {
            const currentRequest = ++unsentRequestId;
            const start = document.getElementById('unsent-start-date').value;
            const end = document.getElementById('unsent-end-date').value;
            const search = document.getElementById('unsent-search').value.trim();
            unsentError.classList.add('d-none');
            if (!start || !end || start > end) {
                unsentError.textContent = 'Isi tanggal awal dan akhir yang valid; tanggal akhir tidak boleh sebelum tanggal awal.';
                unsentError.classList.remove('d-none');
                return;
            }
            unsentPage = targetPage;
            unsentMessageRow('Memuat data...');
            unsentPageLabel.textContent = '';
            unsentPrev.disabled = unsentNext.disabled = true;
            try {
                const { response, result } = await requestJson(routes.unsent, {
                    params: { start_date: start, end_date: end, search, page: String(targetPage) },
                });
                if (!response.ok) throw new Error(result.message || 'Gagal memuat encounter yang belum terkirim.');
                if (currentRequest !== unsentRequestId) return;
                unsentLoaded = true;
                unsentRows.replaceChildren();
                if (!result.data?.length) unsentMessageRow(search
                    ? 'Tidak ada encounter yang cocok dengan pencarian pada rentang tanggal ini.'
                    : 'Tidak ada encounter yang belum terkirim pada rentang tanggal ini.');
                else result.data.forEach(item => {
                    const row = unsentRows.insertRow();
                    const sep = String(item.nosep ?? '').trim();
                    const isSepCanceled = /batal/i.test(sep);
                    const canSend = Boolean(sep && item.noregistrasi && !isSepCanceled);
                    const selectCell = row.insertCell();
                    if (canSend) {
                        const checkbox = document.createElement('input');
                        checkbox.type = 'checkbox';
                        checkbox.className = 'form-check-input serenic-encounter-check';
                        checkbox.value = item.noregistrasi;
                        checkbox.setAttribute('aria-label', `Pilih registrasi ${item.noregistrasi}`);
                        checkbox.addEventListener('change', updateSelection);
                        selectCell.append(checkbox);
                    }
                    addCell(row, item.tglregistrasi);
                    addCell(row, item.noregistrasi);
                    addCell(row, item.norec);
                    addCell(row, item.objectkelompokpasienlastfk);
                    addCell(row, item.nosep);
                    addCell(row, item.statusenabled ? 'Aktif' : 'Nonaktif');
                    const action = row.insertCell();
                    if (canSend) {
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'btn btn-sm btn-light-primary serenic-post-row';
                        button.textContent = 'Kirim Encounter';
                        button.addEventListener('click', () => postEncounter([item.noregistrasi]));
                        action.append(button);
                    } else {
                        action.textContent = isSepCanceled ? 'No. SEP dibatalkan' : 'No. SEP belum ada';
                        action.className = 'text-muted';
                    }
                });
                updateSelection();
                updatePager(unsentPageLabel, unsentPrev, unsentNext, result, targetPage, 'baris');
            } catch (exception) {
                if (currentRequest !== unsentRequestId) return;
                unsentMessageRow('Data gagal dimuat.');
                unsentError.textContent = exception.message;
                unsentError.classList.remove('d-none');
            }
        }

        async function sendSerenic(button) {
            const originalLabel = button.textContent.trim();
            if (!confirm(`Apakah Anda yakin ingin melakukan ${originalLabel.toLowerCase()}?`)) return;

            sendButtons.forEach(item => item.disabled = true);
            button.textContent = 'Mengirim...';
            sendResult.className = 'alert alert-info mb-7';
            sendMessage.textContent = `${originalLabel} sedang diproses...`;
            sendBody.classList.add('d-none');
            sendBody.textContent = '';

            try {
                const { response, result } = await requestJson(`${routes.send}/${button.dataset.action}`, {
                    method: 'POST',
                });
                if (!result.success) {
                    if (result.body) {
                        sendBody.textContent = result.body;
                        sendBody.classList.remove('d-none');
                    }
                    throw new Error(result.message || `Layanan Serenic mengembalikan HTTP ${result.status_code ?? response.status}.`);
                }
                sendResult.className = 'alert alert-success mb-7';
                sendMessage.textContent = `${originalLabel} berhasil (HTTP ${result.status_code}).`;
                if (result.body) {
                    sendBody.textContent = result.body;
                    sendBody.classList.remove('d-none');
                }
                loadSummary(1);
                if (unsentLoaded) loadUnsent(1);
            } catch (exception) {
                sendResult.className = 'alert alert-danger mb-7';
                sendMessage.textContent = `${originalLabel} gagal: ${exception.message}`;
            } finally {
                button.textContent = originalLabel;
                sendButtons.forEach(item => item.disabled = false);
            }
        }

        sendButtons.forEach(button => button.addEventListener('click', () => sendSerenic(button)));

        function messageRow(message) {
            showMessageRow(rows, message, 7);
        }
        function addCell(row, value, className = '') {
            const cell = row.insertCell();
            cell.className = className;
            cell.textContent = value ?? '-';
        }
        async function loadSummary(targetPage = 1) {
            const currentRequest = ++summaryRequestId;
            summaryPage = targetPage;
            error.classList.add('d-none');
            const start = document.getElementById('start-date').value;
            const end = document.getElementById('end-date').value;
            if (start > end) {
                error.textContent = 'Tanggal akhir harus sama dengan atau setelah tanggal awal.';
                error.classList.remove('d-none');
                return;
            }
            messageRow('Memuat data...');
            summaryPageLabel.textContent = '';
            summaryPrev.disabled = summaryNext.disabled = true;
            try {
                const { response, result } = await requestJson(routes.summary, {
                    params: { start_date: start, end_date: end, page: String(targetPage) },
                });
                if (!response.ok) throw new Error(result.message || 'Gagal memuat data monitoring.');
                if (currentRequest !== summaryRequestId) return;
                rows.replaceChildren();
                if (!result.data?.length) return messageRow('Tidak ada pengiriman pada rentang tanggal ini.');
                const number = new Intl.NumberFormat('id-ID');
                result.data.forEach(item => {
                    const row = rows.insertRow();
                    addCell(row, item.ws_service_name, 'fw-semibold');
                    addCell(row, item.tanggal_push);
                    addCell(row, number.format(item.jumlah_dikirim), 'text-end');
                    addCell(row, number.format(item.jumlah_error), 'text-end text-danger fw-semibold');
                    addCell(row, number.format(item.jumlah_unknown), 'text-end text-warning fw-semibold');
                    addCell(row, number.format(item.jumlah_success), 'text-end text-success fw-semibold');
                    const action = row.insertCell();
                    action.className = 'text-end';
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn btn-sm btn-light-primary';
                    button.textContent = 'Lihat Detail';
                    button.addEventListener('click', () => openDetail(item.ws_service_name, item.tanggal_push));
                    action.append(button);
                });
                updatePager(summaryPageLabel, summaryPrev, summaryNext, result, targetPage, 'baris');
            } catch (exception) {
                if (currentRequest !== summaryRequestId) return;
                messageRow('Data gagal dimuat.');
                error.textContent = exception.message;
                error.classList.remove('d-none');
            }
        }
        function formatPayload(payload) {
            if (payload == null) return 'null';
            if (typeof payload === 'string') {
                try { return JSON.stringify(JSON.parse(payload), null, 2); }
                catch { return payload; }
            }
            return JSON.stringify(payload, null, 2);
        }
        function encounterFromPayload(payload) {
            let parsed = payload;
            try {
                if (typeof parsed === 'string') parsed = JSON.parse(parsed);
                if (typeof parsed === 'string') parsed = JSON.parse(parsed);
            } catch { return null; }
            return typeof parsed?.encounter === 'string' && parsed.encounter.trim()
                ? parsed.encounter.trim()
                : null;
        }
        async function updateEncounter(encounter, button, resultBox) {
            if (detailUpdateBusy) return;
            if (!confirm(`Kirim update untuk encounter ${encounter}?`)) return;
            detailUpdateBusy = true;
            list.querySelectorAll('.serenic-update-row').forEach(item => item.disabled = true);
            button.textContent = 'Mengirim...';
            resultBox.className = 'alert alert-info mt-3 mb-0';
            resultBox.textContent = 'Mengirim update encounter...';

            try {
                const { response, result } = await requestJson(routes.updateEncounter, {
                    method: 'POST', body: { encounter },
                });
                if (!response.ok || !result.success) throw new Error(result.message || `HTTP ${result.status_code ?? response.status}`);

                resultBox.className = 'alert alert-success mt-3 mb-0';
                resultBox.textContent = `Update encounter diproses (HTTP ${result.status_code}).`;
                if (result.body) {
                    const body = document.createElement('pre');
                    body.className = 'serenic-json mb-0 mt-3';
                    body.textContent = result.body;
                    resultBox.append(body);
                }
                button.dataset.sent = 'true';
                button.textContent = 'Sudah dikirim';
            } catch (exception) {
                resultBox.className = 'alert alert-danger mt-3 mb-0';
                resultBox.textContent = `Gagal mengirim update: ${exception.message}`;
                button.textContent = 'Kirim Update Encounter';
            } finally {
                detailUpdateBusy = false;
                list.querySelectorAll('.serenic-update-row').forEach(item => item.disabled = item.dataset.sent === 'true');
            }
        }
        function openDetail(service, date) {
            selected = { service, date };
            detailSearch.value = '';
            document.getElementById('serenic-detail-subtitle').textContent = `${service} • ${date}`;
            modal.show();
            loadDetail(1);
        }
        async function loadDetail(targetPage) {
            if (!selected) return;
            const currentRequest = ++requestId;
            const search = detailSearch.value.trim();
            page = targetPage;
            detailError.classList.add('d-none');
            list.textContent = 'Memuat JSON payload...';
            pageLabel.textContent = '';
            prev.disabled = next.disabled = true;
            try {
                const { response, result } = await requestJson(routes.detail, {
                    params: { ...selected, search, page: String(page) },
                });
                if (!response.ok) throw new Error(result.message || 'Gagal memuat detail.');
                if (currentRequest !== requestId) return;
                list.replaceChildren();
                if (!result.data?.length) list.textContent = search
                    ? 'Tidak ada JSON payload yang cocok dengan pencarian ini.'
                    : 'Tidak ada JSON payload untuk service dan tanggal ini.';
                else result.data.forEach((item, index) => {
                    const card = document.createElement('div');
                    card.className = 'border rounded p-4 mb-4';
                    const title = document.createElement('div');
                    title.className = 'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3';
                    const heading = document.createElement('span');
                    heading.className = 'fw-semibold';
                    heading.textContent = `#${(page - 1) * 20 + index + 1} • ${item.push_datetime ?? '-'}`;
                    title.append(heading);
                    const patient = document.createElement('div');
                    patient.className = 'text-muted fs-7 mb-3';
                    patient.textContent = `No. RM: ${item.nocm ?? '-'} • No. Registrasi: ${item.noregistrasi ?? '-'}`;
                    const encounter = encounterFromPayload(item.json_payload);
                    const resultBox = document.createElement('div');
                    if (encounter) {
                        const updateButton = document.createElement('button');
                        updateButton.type = 'button';
                        updateButton.className = 'btn btn-sm btn-light-primary serenic-update-row';
                        updateButton.disabled = detailUpdateBusy;
                        updateButton.textContent = 'Kirim Update Encounter';
                        updateButton.title = `Kirim update untuk encounter ${encounter}`;
                        updateButton.addEventListener('click', () => updateEncounter(encounter, updateButton, resultBox));
                        title.append(updateButton);
                    }
                    const pre = document.createElement('pre');
                    pre.className = 'serenic-json bg-light rounded p-4 mb-0';
                    pre.textContent = formatPayload(item.json_payload);
                    card.append(title, patient, pre, resultBox);
                    list.append(card);
                });
                updatePager(pageLabel, prev, next, result, page, 'data');
            } catch (exception) {
                if (currentRequest !== requestId) return;
                list.replaceChildren();
                detailError.textContent = exception.message;
                detailError.classList.remove('d-none');
            }
        }
        document.getElementById('serenic-filter').addEventListener('submit', event => { event.preventDefault(); loadSummary(1); });
        document.getElementById('serenic-detail-filter').addEventListener('submit', event => { event.preventDefault(); loadDetail(1); });
        document.getElementById('serenic-unsent-filter').addEventListener('submit', event => { event.preventDefault(); loadUnsent(1); });
        document.getElementById('serenic-unsent-tab').addEventListener('shown.bs.tab', () => { if (!unsentLoaded) loadUnsent(1); });
        unsentPrev.addEventListener('click', () => loadUnsent(unsentPage - 1));
        unsentNext.addEventListener('click', () => loadUnsent(unsentPage + 1));
        summaryPrev.addEventListener('click', () => loadSummary(summaryPage - 1));
        summaryNext.addEventListener('click', () => loadSummary(summaryPage + 1));
        prev.addEventListener('click', () => loadDetail(page - 1));
        next.addEventListener('click', () => loadDetail(page + 1));
        modalElement.addEventListener('hidden.bs.modal', () => { selected = null; requestId++; });
        loadSummary();
    });
</script>
@endsection
