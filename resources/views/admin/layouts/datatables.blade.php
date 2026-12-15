{{-- Any admin table with data-datatable gets search, sorting and pages; data-datatable="nosearch" where the page has its own search. --}}
<style>
  .dt-container{font-size:13.5px}
  .dt-container>.dt-layout-row:not(.dt-layout-table){padding:0 16px}
  .sd-card .dt-container>.dt-layout-row:not(.dt-layout-table){padding:0}
  .dt-container .dt-search input,.sd-card .dt-container .dt-search input{height:38px;border-radius:999px;border:1px solid #D1D5DB;padding:0 14px;background:#fff}
  .dt-container .dt-length select,.sd-card .dt-container .dt-length select{height:34px;border-radius:10px;border:1px solid #D1D5DB;padding:0 8px;background:#fff}
  .dt-container .dt-length label,.sd-card .dt-container .dt-length label{flex-direction:row;display:inline}
  table.dataTable tbody tr:hover>*{background:#FFFAF5}
  table.dataTable th,table.dataTable th .dt-column-title,table.dataTable td.dt-type-numeric,table.dataTable td.dt-type-date{text-align:left}
</style>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/datatables.net-dt@2.1.8/css/dataTables.dataTables.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/datatables.net@2.1.8/js/dataTables.min.js"></script>
<script>
  // If the CDN is blocked the plain table still shows.
  if (window.DataTable) document.querySelectorAll('table[data-datatable]').forEach(function (t) {
    // The "nothing here" row spans all columns, which DataTables cannot read.
    if (t.querySelector('tbody td[colspan]')) return;
    var fixed = [];
    t.querySelectorAll('thead th').forEach(function (th, i) { if (/^(image|actions?)$/i.test(th.textContent.trim())) fixed.push(i); });
    new DataTable(t, {
      order: [], pageLength: 25, autoWidth: false,
      searching: t.dataset.datatable !== 'nosearch',
      columnDefs: [{ targets: fixed, orderable: false }],
      language: { search: '', searchPlaceholder: 'Search…' },
      initComplete: function () {
        var box = document.createElement('div'); box.style.overflowX = 'auto';
        t.parentNode.insertBefore(box, t); box.appendChild(t);
      }
    });
  });
</script>
