@extends('template.layout')

@section('custom_css')
<style>
  .app-card {
    position: relative;
    transition: transform .2s ease, box-shadow .2s ease;
    cursor: pointer;
  }

  .app-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 30px rgba(59, 130, 246, 0.15);
  }

  .app-thumb {
    height: 200px;
    width: auto;
    max-width: 100%;
    object-fit: contain;
    display: block;
    margin: 0 auto;
  }

  /* Placeholder untuk gambar kosong */
  .app-placeholder {
    width: 100%;
    height: 200px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: rgba(255,255,255,0.9);
    border-radius: .5rem;
  }

  .app-title {
    color: #0f172a;
    font-weight: 700;
    font-size: 1rem;
    line-height: 1.3;
    margin: 1rem 0 0 0;
  }

  /* Tombol juknis di kanan bawah */
  .app-juknis-btn {
    position: absolute;
    right: 1rem;
    bottom: 1rem;
    z-index: 2;
  }

  .btn-juknis {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(255,255,255,.95);
    border: none;
    box-shadow: 0 4px 12px rgba(0,0,0,.25);
    transition: all .2s ease;
    color: #3b82f6;
    font-size: 1.1rem;
    cursor: pointer;
  }

  .btn-juknis:hover {
    background: #3b82f6;
    color: #fff;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(59, 130, 246, 0.4);
  }



  /* Search section */
  .search-section {
    background: #fff;
    border-radius: 1rem;
    padding: 1.5rem;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
  }

  .search-input-group {
    max-width: 600px;
    margin: 0 auto;
  }

  /* Pagination */
  .pagination-sm .page-link {
    border-radius: .375rem;
    margin: 0 .15rem;
  }

  .pagination-sm .page-item.active .page-link {
    background-color: #3b82f6;
    border-color: #3b82f6;
  }
</style>
@endsection


@section('content')
<div class="bg-light py-4">
  <div class="container-xxl">

    {{-- Header --}}
    <div class="text-center mb-4">
      <div class="d-flex justify-content-center align-items-center gap-2 mb-2">
        <img src="{{ asset('assets/img/favicon.png') }}" alt="Logo" style="height:36px;">
        <div class="fs-4 fw-bold text-dark">INSTALASI <span class="text-primary">SIMRS</span></div>
      </div>
      <div class="fw-semibold text-muted">Aplikasi penunjang pelayanan dan unit RS</div>
    </div>

    {{-- Search --}}
    <div class="search-section mb-4">
      <div class="search-input-group">
        <div class="input-group">
          <span class="input-group-text bg-white border-end-0">
            <i class="fa fa-search text-primary"></i>
          </span>
          <input id="searchInput"
                 type="text"
                 class="form-control border-start-0"
                 placeholder="Cari aplikasi atau kata kunci...">
        </div>
        <small class="text-muted d-block mt-2 text-center">
          Pencarian langsung, hasil diperbarui otomatis
        </small>
      </div>
    </div>

    {{-- Grid Aplikasi --}}
    <div id="appListContainer" class="row g-4"></div>

    {{-- Pagination --}}
    <div class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-3">
      <div id="paginationInfo" class="text-muted small"></div>
      <div id="paginationContainer"></div>
    </div>

    {{-- Footer --}}
    <div class="text-center text-muted small mt-4">
      Created by SIMRS &copy; 2026. All rights reserved.
    </div>

  </div>
</div>
@endsection

@section('custom_js')
<script>
$(document).ready(function () {
  let currentPage = 1;
  let currentSearch = '';
  let searchTimer = null;

  function esc(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function isAbsoluteUrl(url) {
    return /^https?:\/\//i.test(url || '');
  }

  function buildLink(itemUrl) {
    if (!itemUrl) return '#';
    // kalau item.url full url -> pakai langsung
    if (isAbsoluteUrl(itemUrl)) return itemUrl;
    // kalau item.url slug/path -> gabung ke preview-dokumen/
    // pastikan tidak dobel slash
    itemUrl = String(itemUrl).replace(/^\/+/, '');
    return `preview-dokumen/${itemUrl}`;
  }

  function buildJuknisLink(filename) {
    if (!filename) return '#';
    return `/preview-dokumen/${encodeURIComponent(filename)}`;
  }

  function renderCard(item) {
    const name = esc(item.nama_aplikasi ?? 'Aplikasi');
    const link = buildLink(item.url);

    // Image atau placeholder
    const imageContent = item.image_url
      ? `<img src="${esc(item.image_url)}" class="app-thumb" alt="${name}">`
      : `<div class="app-placeholder">
           <div class="text-center px-3">
             <i class="fa fa-image fa-3x mb-2 opacity-75"></i>
             <div class="fw-semibold">Tidak ada gambar</div>
           </div>
         </div>`;
    const juknisBtn = item.file_juknis
      ? `<div class="app-juknis-btn">
          <a class="btn-juknis bg-primary border-0"
             title="Download Juknis"
             href="${esc(buildJuknisLink(item.file_juknis))}"
             download>
            <i class="fa-solid fa-download text-white"></i>
          </a>
        </div>`
      : '';


    return `
      <div class="col-12 col-sm-6 col-lg-4 col-xl-3">
        <div class="app-card border border-gray-500 border-active active rounded p-10 border-3 hover-elevate-up"
             data-link="${esc(link)}">
          <div class="text-center">
            ${imageContent}
            <h5 class="app-title">${name}</h5>
            <small class="text-muted">Klik di sini untuk mengakses laman</small>
          </div>
          ${juknisBtn}
        </div>
      </div>
    `;
  }

  function renderInfo(meta) {
    if (!meta || meta.total === 0) {
      $('#paginationInfo').text('');
      return;
    }
    $('#paginationInfo').text(`Menampilkan ${meta.from}-${meta.to} dari ${meta.total} data`);
  }

  function renderPagination(meta) {
    const container = $('#paginationContainer');
    container.empty();
    if (!meta || meta.last_page <= 1) return;

    const current = meta.current_page;
    const last = meta.last_page;
    const win = 2;

    let start = Math.max(1, current - win);
    let end = Math.min(last, current + win);

    if (current <= 2) end = Math.min(last, 1 + win * 2 + 1);
    if (current >= last - 1) start = Math.max(1, last - (win * 2) - 1);

    let html = `<ul class="pagination pagination-sm mb-0">`;

    html += `
      <li class="page-item ${current <= 1 ? 'disabled' : ''}">
        <a class="page-link page-nav" href="#" data-page="${current - 1}">&laquo;</a>
      </li>`;

    if (start > 1) {
      html += `<li class="page-item"><a class="page-link page-nav" href="#" data-page="1">1</a></li>`;
      if (start > 2) html += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
    }

    for (let i = start; i <= end; i++) {
      html += `
        <li class="page-item ${i === current ? 'active' : ''}">
          <a class="page-link page-nav" href="#" data-page="${i}">${i}</a>
        </li>`;
    }

    if (end < last) {
      if (end < last - 1) html += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
      html += `<li class="page-item"><a class="page-link page-nav" href="#" data-page="${last}">${last}</a></li>`;
    }

    html += `
      <li class="page-item ${current >= last ? 'disabled' : ''}">
        <a class="page-link page-nav" href="#" data-page="${current + 1}">&raquo;</a>
      </li>`;

    html += `</ul>`;
    container.html(html);
  }

  function loadAplikasi() {
    $.ajax({
      url: '/list-aplikasi/data',
      type: 'GET',
      data: { search: currentSearch, page: currentPage },
      success: function (res) {
        const container = $('#appListContainer');
        container.empty();

        if (!res || !res.status) {
          container.html(`
            <div class="col-12">
              <div class="alert alert-danger text-center mb-0">
                <i class="fa fa-exclamation-circle me-2"></i>Response tidak valid
              </div>
            </div>`);
          $('#paginationInfo').text('');
          $('#paginationContainer').empty();
          return;
        }

        if (!res.data || res.data.length === 0) {
          const message = currentSearch
            ? `Tidak ditemukan hasil untuk "<strong>${esc(currentSearch)}</strong>"`
            : 'Belum ada data aplikasi';
          container.html(`
            <div class="col-12">
              <div class="alert alert-secondary text-center mb-0">
                <i class="fa fa-info-circle me-2"></i>${message}
              </div>
            </div>`);
        } else {
          res.data.forEach(item => container.append(renderCard(item)));
        }

        renderInfo(res.meta);
        renderPagination(res.meta);
      },
      error: function () {
        $('#appListContainer').html(`
          <div class="col-12">
            <div class="alert alert-danger text-center mb-0">
              <i class="fa fa-times-circle me-2"></i> Gagal mengambil data aplikasi
            </div>
          </div>`);
        $('#paginationInfo').text('');
        $('#paginationContainer').empty();
      }
    });
  }

  // Pagination click
  $(document).on('click', '.page-nav', function (e) {
    e.preventDefault();
    const page = parseInt($(this).data('page'), 10);
    if (!page || page < 1) return;
    if ($(this).closest('.page-item').hasClass('disabled') ||
        $(this).closest('.page-item').hasClass('active')) return;

    currentPage = page;
    loadAplikasi();
    $('html, body').animate({ scrollTop: 0 }, 300);
  });

  // Klik tombol juknis (STOP bubble biar card gak ikut kebuka)
  $(document).on('click', '.btn-juknis', function (e) {
    e.stopPropagation();
    // biarkan default <a> berjalan (download)
  });

  // Card click
  $(document).on('click', '.app-card', function () {
    const link = $(this).data('link');
    if (!link || link === '#') return;
    window.open(link, '_blank');
  });

  // Search input debounce
  $('#searchInput').on('input', function () {
    const value = $(this).val().trim();
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      currentSearch = value;
      currentPage = 1;
      loadAplikasi();
    }, 350);
  });

  // Initial load
  loadAplikasi();
});
</script>
@endsection
