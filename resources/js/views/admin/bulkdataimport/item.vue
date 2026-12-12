<template>
  <div class="col-md-12 item-import-container pb-5">
    <!-- Page Header Breadcrumb & Actions -->
    <div class="card shadow-sm border-0 mb-3 rounded-3">
      <div class="card-body p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-2">
          <div class="header-icon-box theme-bg text-white shadow-sm">
            <i class="fas fa-file-import fs-5"></i>
          </div>
          <div>
            <h5 class="mb-0 fw-bold theme-text">{{ $t('Bulk Item & Price Import / Custom Export') }}</h5>
            <small class="text-secondary">{{ $t('Filter & queue products to export Excel/CSV, update prices, and re-upload') }}</small>
          </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          <!-- Popup Instructions Button -->
          <button
            type="button"
            class="btn btn-outline-info d-inline-flex align-items-center gap-2 shadow-sm fw-semibold"
            @click="showGuideModal = true"
          >
            <i class="fas fa-question-circle fs-6"></i>
            <span>{{ $t('Import Steps & Column Guide') }}</span>
          </button>

          <!-- Sample XLSX & CSV Buttons -->
          <button
            type="button"
            class="btn btn-outline-primary d-inline-flex align-items-center gap-1 shadow-sm fw-semibold"
            @click="downloadSample('xlsx')"
          >
            <i class="fas fa-file-excel text-success"></i>
            <span>{{ $t('Sample .XLSX') }}</span>
          </button>
          <button
            type="button"
            class="btn btn-outline-success d-inline-flex align-items-center gap-1 shadow-sm fw-semibold"
            @click="downloadSample('csv')"
          >
            <i class="fas fa-file-csv"></i>
            <span>{{ $t('Sample .CSV') }}</span>
          </button>

          <!-- Back to Item List -->
          <router-link
            :to="{ name: 'item.index' }"
            class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 shadow-sm"
          >
            <i class="fas fa-boxes"></i>
            <span>{{ $t('Item List') }}</span>
          </router-link>
        </div>
      </div>
    </div>

    <!-- Main Dual-Pane Layout -->
    <div class="row g-3">
      <!-- 🔍 Left Column: Custom Product Search, Filter & Export Queue Builder -->
      <div class="col-lg-7">
        <div class="card shadow-sm border-0 rounded-3 mb-3">
          <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-filter text-primary"></i>
              <h6 class="mb-0 fw-bold text-dark">{{ $t('Step 1: Search & Filter Products for Custom Export') }}</h6>
            </div>
            <div class="d-flex align-items-center gap-1" v-if="searchMeta.total > 0">
              <button
                type="button"
                class="btn btn-xs btn-outline-primary fw-semibold"
                @click="exportFiltered('xlsx')"
                :disabled="isExporting"
                :title="$t('Download all filtered products directly as Excel')"
              >
                <i class="fas fa-file-excel me-1"></i> {{ $t('Export All') }} ({{ searchMeta.total }}) .XLSX
              </button>
              <button
                type="button"
                class="btn btn-xs btn-outline-success fw-semibold"
                @click="exportFiltered('csv')"
                :disabled="isExporting"
              >
                <i class="fas fa-file-csv me-1"></i> .CSV
              </button>
            </div>
          </div>

          <div class="card-body p-3">
            <!-- Filters Row -->
            <div class="row g-2 mb-3">
              <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-bold text-muted mb-1">{{ $t('Category') }}</label>
                <select class="form-select form-select-sm" v-model="filters.category_id" @change="onCategoryFilterChange">
                  <option value="">-- {{ $t('All Categories') }} --</option>
                  <option v-for="cat in categories" :key="'cat_' + cat.id" :value="cat.id">{{ cat.title }}</option>
                </select>
              </div>
              <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-bold text-muted mb-1">{{ $t('Brand') }}</label>
                <select class="form-select form-select-sm" v-model="filters.brand_id" @change="onBrandFilterChange">
                  <option value="">-- {{ $t('All Brands') }} --</option>
                  <option v-for="b in brands" :key="'br_' + b.id" :value="b.id">{{ b.title }}</option>
                </select>
              </div>
              <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-bold text-muted mb-1">{{ $t('Series') }}</label>
                <select class="form-select form-select-sm" v-model="filters.series_id" @change="searchProducts(1)">
                  <option value="">-- {{ $t('All Series') }} --</option>
                  <option v-for="s in seriesList" :key="'sr_' + s.id" :value="s.id">{{ s.title }}</option>
                </select>
              </div>

              <div class="col-md-4 col-sm-6">
                <label class="form-label small fw-bold text-muted mb-1">{{ $t('Price / Stock Filter') }}</label>
                <select class="form-select form-select-sm" v-model="filters.price_filter" @change="searchProducts(1)">
                  <option value="all">{{ $t('All Active Products') }}</option>
                  <option value="zero_price">{{ $t('Missing / Zero Price Only') }}</option>
                  <option value="has_stock">{{ $t('In Stock Only') }}</option>
                </select>
              </div>
              <div class="col-md-8 col-sm-12">
                <label class="form-label small fw-bold text-muted mb-1">{{ $t('Search Product (Name, Barcode, SKU, Model)') }}</label>
                <div class="input-group input-group-sm">
                  <input
                    type="text"
                    class="form-control"
                    v-model="filters.keyword"
                    @keyup.enter="searchProducts(1)"
                    @input="debouncedSearch"
                    :placeholder="$t('Type product name, barcode, SKU or model...')"
                  >
                  <button type="button" class="btn theme_search_btn px-3" @click="searchProducts(1)" :disabled="isSearching">
                    <i class="fas" :class="isSearching ? 'fa-spinner fa-spin' : 'fa-search'"></i>
                    <span class="ms-1 d-none d-sm-inline">{{ $t('Search') }}</span>
                  </button>
                  <button type="button" class="btn btn-outline-secondary" @click="resetFilters" :title="$t('Reset Filters')">
                    <i class="fas fa-sync-alt"></i>
                  </button>
                </div>
              </div>
            </div>

            <!-- Matching Results Header Actions -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 px-1">
              <div class="small text-secondary font-monospace">
                {{ $t('Found:') }} <strong class="text-dark">{{ searchMeta.total }}</strong> {{ $t('products') }}
              </div>
              <div class="d-flex align-items-center gap-2" v-if="foundItems.length > 0">
                <button type="button" class="btn btn-xs btn-outline-dark fw-semibold" @click="toggleSelectPage">
                  <i class="fas" :class="isPageAllQueued ? 'fa-check-square text-success' : 'fa-square'"></i>
                  {{ isPageAllQueued ? $t('Unselect Page') : $t('Select Page') }}
                </button>
                <button
                  type="button"
                  class="btn btn-xs btn-primary fw-semibold"
                  @click="addAllFilteredToQueue"
                  :disabled="isAddingAll || searchMeta.total === 0"
                >
                  <i class="fas" :class="isAddingAll ? 'fa-spinner fa-spin' : 'fa-layer-group'"></i>
                  {{ $t('Queue All Matching') }} ({{ Math.min(searchMeta.total, 500) }})
                </button>
              </div>
            </div>

            <!-- Matching Products Table -->
            <div class="table-responsive border rounded" style="max-height: 290px; overflow-y: auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light small sticky-top">
                  <tr>
                    <th class="text-center" style="width: 36px;">
                      <input type="checkbox" class="form-check-input cursor-pointer" :checked="isPageAllQueued" @change="toggleSelectPage" :disabled="foundItems.length === 0">
                    </th>
                    <th>{{ $t('Product & Barcode') }}</th>
                    <th>{{ $t('Category / Brand') }}</th>
                    <th class="text-end">{{ $t('Retail / Wholesale') }}</th>
                    <th class="text-center">{{ $t('Stock') }}</th>
                  </tr>
                </thead>
                <tbody class="small">
                  <tr v-if="isSearching">
                    <td colspan="5" class="text-center py-4 text-muted">
                      <i class="fas fa-spinner fa-spin me-1"></i> {{ $t('Searching products...') }}
                    </td>
                  </tr>
                  <tr v-else-if="foundItems.length === 0">
                    <td colspan="5" class="text-center py-4 text-muted">
                      <i class="fas fa-box-open fs-4 d-block mb-1 opacity-50"></i>
                      {{ $t('No matching products found. Try changing filters or search keyword.') }}
                    </td>
                  </tr>
                  <tr
                    v-else
                    v-for="it in foundItems"
                    :key="'f_' + it.id"
                    class="cursor-pointer"
                    :class="{ 'table-success bg-opacity-10': isQueued(it.id) }"
                    @click="toggleQueueItem(it)"
                  >
                    <td class="text-center" @click.stop>
                      <input
                        type="checkbox"
                        class="form-check-input cursor-pointer"
                        :checked="isQueued(it.id)"
                        @change="toggleQueueItem(it)"
                      >
                    </td>
                    <td>
                      <div class="fw-semibold text-dark">{{ it.title }}</div>
                      <div class="font-monospace text-muted" style="font-size: 11px;">
                        <span>#{{ it.barcode }}</span>
                        <span v-if="it.sku"> | SKU: {{ it.sku }}</span>
                        <span v-if="it.variants_count > 1" class="badge bg-info-soft text-info ms-1">{{ it.variants_count }} variants</span>
                      </div>
                    </td>
                    <td>
                      <div class="text-dark">{{ it.category_title }}</div>
                      <small class="text-muted" v-if="it.brand_title && it.brand_title !== '-'">{{ it.brand_title }}</small>
                    </td>
                    <td class="text-end font-monospace text-nowrap">
                      <div class="fw-bold text-primary">R: ৳{{ formatPrice(it.retail_price) }}</div>
                      <div class="text-success" style="font-size: 11px;">W: ৳{{ formatPrice(it.wholesale_price) }}</div>
                    </td>
                    <td class="text-center font-monospace">
                      <span class="badge" :class="it.current_stock > 0 ? 'bg-light text-dark border' : 'bg-danger-soft text-danger'">
                        {{ it.current_stock }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Pagination Controls -->
            <div v-if="searchMeta.last_page > 1" class="d-flex justify-content-between align-items-center mt-2">
              <small class="text-muted font-monospace">
                Page {{ searchMeta.current_page }} / {{ searchMeta.last_page }}
              </small>
              <div class="btn-group btn-group-xs">
                <button type="button" class="btn btn-outline-secondary btn-xs" :disabled="searchMeta.current_page <= 1" @click="searchProducts(searchMeta.current_page - 1)">
                  &laquo; Prev
                </button>
                <button type="button" class="btn btn-outline-secondary btn-xs" :disabled="searchMeta.current_page >= searchMeta.last_page" @click="searchProducts(searchMeta.current_page + 1)">
                  Next &raquo;
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- 📦 Selected Export Queue Card -->
        <div class="card shadow-sm border-0 rounded-3 border-start border-4 border-success">
          <div class="card-header bg-white py-2.5 px-3 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-layer-group text-success"></i>
              <h6 class="mb-0 fw-bold text-dark">
                {{ $t('Selected Export Queue') }}
                <span class="badge bg-success ms-1 font-monospace">{{ exportQueue.length }}</span>
              </h6>
            </div>
            <button
              v-if="exportQueue.length > 0"
              type="button"
              class="btn btn-xs btn-outline-danger fw-semibold"
              @click="clearQueue"
            >
              <i class="fas fa-trash-alt me-1"></i> {{ $t('Clear Queue') }}
            </button>
          </div>

          <div class="card-body p-3">
            <div v-if="exportQueue.length === 0" class="text-center py-3 text-muted small">
              <i class="fas fa-check-double text-success me-1"></i>
              উপরের তালিকা থেকে যেকোনো প্রোডাক্টে টিক দিলে তা এখানে Export Queue-তে যুক্ত হবে।
            </div>
            <div v-else>
              <div class="table-responsive border rounded mb-3" style="max-height: 200px; overflow-y: auto;">
                <table class="table table-sm table-hover align-middle mb-0">
                  <thead class="table-light small sticky-top">
                    <tr>
                      <th>{{ $t('Product') }}</th>
                      <th>{{ $t('Category') }}</th>
                      <th class="text-end">{{ $t('Retail / Wholesale') }}</th>
                      <th class="text-center" style="width: 40px;"></th>
                    </tr>
                  </thead>
                  <tbody class="small">
                    <tr v-for="(qItem, qIdx) in exportQueue" :key="'q_' + qItem.id">
                      <td>
                        <div class="fw-semibold text-dark">{{ qItem.title }}</div>
                        <small class="font-monospace text-muted">#{{ qItem.barcode }}</small>
                      </td>
                      <td>{{ qItem.category_title }}</td>
                      <td class="text-end font-monospace text-nowrap">
                        <span class="text-primary fw-bold">৳{{ formatPrice(qItem.retail_price) }}</span> /
                        <span class="text-success">৳{{ formatPrice(qItem.wholesale_price) }}</span>
                      </td>
                      <td class="text-center">
                        <button type="button" class="btn btn-xs btn-link text-danger p-0" @click="removeFromQueue(qIdx)" :title="$t('Remove')">
                          <i class="fas fa-times-circle"></i>
                        </button>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div class="row g-2">
                <div class="col-sm-7">
                  <button
                    type="button"
                    class="btn btn-success w-100 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2"
                    @click="exportQueueFile('xlsx')"
                    :disabled="isExporting"
                  >
                    <span v-if="isExporting" class="spinner-border spinner-border-sm"></span>
                    <i v-else class="fas fa-file-excel"></i>
                    <span>{{ $t('Download Queue Excel (.XLSX)') }}</span>
                  </button>
                </div>
                <div class="col-sm-5">
                  <button
                    type="button"
                    class="btn btn-outline-success w-100 fw-bold shadow-sm d-flex align-items-center justify-content-center gap-2"
                    @click="exportQueueFile('csv')"
                    :disabled="isExporting"
                  >
                    <i class="fas fa-file-csv"></i>
                    <span>{{ $t('Download .CSV') }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- 📤 Right Column: Upload Edited / New Excel or CSV File -->
      <div class="col-lg-5">
        <div class="card shadow-sm border-0 h-100 rounded-3">
          <div class="card-header bg-white py-3 border-bottom d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-cloud-upload-alt text-success fs-5"></i>
              <h6 class="mb-0 fw-bold text-dark">{{ $t('Step 2: Upload Excel / CSV File') }}</h6>
            </div>
            <button type="button" class="btn btn-xs btn-outline-info fw-semibold" @click="showGuideModal = true">
              <i class="fas fa-info-circle me-1"></i> {{ $t('Rules') }}
            </button>
          </div>
          <div class="card-body p-3 p-md-4 d-flex flex-column justify-content-between">
            <form @submit.prevent="submitImport(false)" enctype="multipart/form-data">
              <!-- Drag and Drop Dropzone -->
              <div
                class="upload-dropzone p-4 text-center rounded-3 border-2 border-dashed mb-3"
                :class="{ 'border-primary bg-primary-soft': isDragging, 'bg-light': !isDragging }"
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleFileDrop"
                @click="$refs.fileInput.click()"
              >
                <input
                  type="file"
                  ref="fileInput"
                  class="d-none"
                  accept=".csv, .xlsx, .xls, text/csv"
                  @change="onFileSelected"
                />

                <div v-if="!selectedFile">
                  <div class="upload-icon-circle mx-auto mb-2 text-primary">
                    <i class="fas fa-file-upload fs-3"></i>
                  </div>
                  <h6 class="fw-bold text-dark mb-1">{{ $t('Click or drag and drop file here') }}</h6>
                  <p class="text-secondary small mb-2">{{ $t('Supported Formats:') }} <strong>.XLSX</strong>, <strong>.CSV</strong>, <strong>.XLS</strong></p>
                  <span class="btn btn-sm btn-outline-primary px-3 rounded-pill fw-semibold">
                    <i class="fas fa-folder-open me-1"></i> {{ $t('Browse File') }}
                  </span>
                </div>

                <div v-else class="selected-file-info py-2">
                  <div class="upload-icon-circle mx-auto mb-2 text-success bg-success-soft">
                    <i class="fas fa-file-excel fs-3"></i>
                  </div>
                  <h6 class="fw-bold text-dark mb-1 text-truncate" style="max-width: 280px; margin: 0 auto;">
                    {{ selectedFile.name }}
                  </h6>
                  <span class="badge bg-secondary mb-2">{{ formatFileSize(selectedFile.size) }}</span>
                  <div>
                    <button
                      type="button"
                      class="btn btn-xs btn-outline-danger px-2 rounded-pill"
                      @click.stop="removeFile"
                    >
                      <i class="fas fa-times me-1"></i> {{ $t('Remove File') }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- Upsert Option Toggle (Default ON for smooth Export -> Edit -> Re-upload workflow) -->
              <div class="p-3 mb-3 rounded-3 border" :class="upsertMode ? 'bg-success bg-opacity-10 border-success' : 'bg-light'">
                <div class="form-check form-switch m-0">
                  <input class="form-check-input cursor-pointer" type="checkbox" id="upsertSwitch" v-model="upsertMode" @change="importResult = null">
                  <label class="form-check-label fw-bold text-dark cursor-pointer small" for="upsertSwitch">
                    {{ $t('Update Existing Items & Prices (Upsert Mode)') }}
                  </label>
                </div>
                <small class="text-muted d-block mt-1" style="font-size: 11px;">
                  {{ upsertMode
                    ? 'চালু আছে: ডাউনলোড করা ফাইলের দাম/তথ্য এডিট করে আপলোড করলে পুরনো আইটেম আপডেট হবে এবং নতুন রো থাকলে তৈরি হবে।'
                    : 'বন্ধ আছে: শুধু নতুন আইটেম ইম্পোর্ট হবে; পুরনো বারকোড/আইটেম থাকলে স্কিপ করবে।' }}
                </small>
              </div>

              <!-- Action Buttons: Preview & Start Import -->
              <div class="row g-2">
                <div class="col-5">
                  <button
                    type="button"
                    class="btn btn-outline-primary w-100 py-2.5 rounded-3 shadow-sm fw-bold d-flex align-items-center justify-content-center gap-1"
                    :disabled="!selectedFile || isUploading"
                    @click="submitImport(true)"
                  >
                    <i class="fas fa-search"></i>
                    <span>{{ $t('Preview') }}</span>
                  </button>
                </div>
                <div class="col-7">
                  <button
                    type="submit"
                    class="btn theme_search_btn w-100 py-2.5 rounded-3 shadow-sm d-flex align-items-center justify-content-center gap-2"
                    :disabled="!selectedFile || isUploading"
                  >
                    <span v-if="isUploading" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                    <i v-else class="fas fa-check-circle"></i>
                    <span>{{ isUploading ? $t('Processing...') : $t('Start Import Items') }}</span>
                  </button>
                </div>
              </div>
            </form>

            <!-- Quick Instructions Tip Box -->
            <div class="mt-4 p-3 rounded-2 bg-light border d-flex align-items-center justify-content-between gap-2">
              <div>
                <div class="fw-bold small text-dark"><i class="fas fa-lightbulb text-warning me-1"></i> {{ $t('Quick Workflow Tip') }}</div>
                <div class="text-muted" style="font-size: 11px;">
                  বাম পাশ থেকে প্রোডাক্ট Queue-তে নিয়ে Excel ডাউনলোড করুন → দাম পরিবর্তন করুন → এখানে Upsert চালু রেখে আপলোড করুন।
                </div>
              </div>
              <button
                type="button"
                class="btn btn-xs btn-outline-info fw-bold px-2.5 py-1.5 rounded-pill text-nowrap"
                @click="showGuideModal = true"
              >
                {{ $t('View Steps') }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- 📊 Real-time Result, Preview & Error Audit Section -->
    <div class="row mt-4" v-if="importResult">
      <div class="col-12">
        <!-- Success / Preview Banner -->
        <div
          v-if="importResult.success && (importResult.imported_count > 0 || importResult.updated_count > 0 || importResult.variants_count > 0)"
          class="alert shadow-sm rounded-3 d-flex flex-wrap align-items-center justify-content-between p-3 mb-3 border-0 border-start border-5"
          :class="importResult.dry_run ? 'alert-info border-info' : 'alert-success border-success'"
        >
          <div class="d-flex align-items-center gap-2">
            <i class="fas fs-4" :class="importResult.dry_run ? 'fa-eye text-info' : 'fa-check-circle text-success'"></i>
            <div>
              <h6 class="mb-0 fw-bold" :class="importResult.dry_run ? 'text-info' : 'text-success'">
                {{ importResult.dry_run ? $t('Dry-Run Preview Ready (Not Saved Yet)') : $t('Import Completed Successfully!') }}
              </h6>
              <span class="small text-dark font-monospace">
                নতুন আইটেম: <strong>{{ importResult.imported_count || 0 }}</strong> |
                আপডেট আইটেম: <strong>{{ importResult.updated_count || 0 }}</strong> |
                প্রাইস/ভ্যারিয়েন্ট: <strong>{{ importResult.variants_count || 0 }}</strong>
              </span>
            </div>
          </div>
          <div class="d-flex gap-2">
            <button
              v-if="importResult.dry_run"
              type="button"
              class="btn btn-sm btn-success fw-bold px-3"
              @click="submitImport(false)"
              :disabled="isUploading"
            >
              <i class="fas fa-save me-1"></i> {{ $t('Confirm & Save Now') }}
            </button>
            <router-link v-else :to="{ name: 'item.index' }" class="btn btn-sm btn-success fw-bold px-3">
              <i class="fas fa-list me-1"></i> {{ $t('View Item List') }}
            </router-link>
          </div>
        </div>

        <!-- Warnings Alert -->
        <div v-if="importResult.warnings && importResult.warnings.length > 0" class="alert alert-warning border-start border-warning border-4 shadow-sm mb-3">
          <div class="fw-bold small mb-1"><i class="fas fa-exclamation-circle me-1"></i> {{ $t('Price Consistency Warnings') }} ({{ importResult.warnings.length }})</div>
          <ul class="mb-0 small ps-3">
            <li v-for="(w, wIdx) in importResult.warnings.slice(0, 10)" :key="'w_' + wIdx">{{ w.message }}</li>
          </ul>
        </div>

        <!-- Preview / Processed Rows Table -->
        <div v-if="importResult.preview_rows && importResult.preview_rows.length > 0" class="card shadow-sm border-0 rounded-3 mb-3">
          <div class="card-header bg-white py-2.5 d-flex justify-content-between align-items-center border-bottom">
            <h6 class="mb-0 fw-bold text-dark">
              <i class="fas fa-table me-1 text-primary"></i>
              {{ importResult.dry_run ? $t('Dry-Run Preview Rows') : $t('Processed Items & Prices') }}
              <span class="badge bg-primary ms-1">{{ importResult.preview_rows.length }}</span>
            </h6>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 300px; overflow-y: auto;">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light small">
                  <tr>
                    <th class="text-center">Row</th>
                    <th>Action</th>
                    <th>Title</th>
                    <th>Barcode / SKU</th>
                    <th>Variant</th>
                    <th class="text-end">Purchase</th>
                    <th class="text-end">Retail</th>
                    <th class="text-end">Wholesale</th>
                    <th class="text-center">Qty</th>
                  </tr>
                </thead>
                <tbody class="small font-monospace">
                  <tr v-for="(pr, pIdx) in importResult.preview_rows" :key="'pr_' + pIdx">
                    <td class="text-center">{{ pr.row }}</td>
                    <td>
                      <span class="badge" :class="pr.action === 'Created' ? 'bg-success' : (pr.action === 'Updated' ? 'bg-info text-dark' : 'bg-secondary')">
                        {{ pr.action }}
                      </span>
                    </td>
                    <td class="font-sans-serif fw-semibold">{{ pr.title }}</td>
                    <td>{{ pr.barcode }} <span v-if="pr.sku" class="text-muted">/ {{ pr.sku }}</span></td>
                    <td>{{ pr.variant }}</td>
                    <td class="text-end">{{ formatPrice(pr.purchase_price) }}</td>
                    <td class="text-end fw-bold text-primary">{{ formatPrice(pr.retail_price) }}</td>
                    <td class="text-end fw-bold text-success">{{ formatPrice(pr.wholesale_price) }}</td>
                    <td class="text-center">{{ pr.opening_qty }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- Failure / Error Audit Table -->
        <div
          v-if="importResult.failures && importResult.failures.length > 0"
          class="card shadow-sm border-0 rounded-3 border-start border-danger border-5"
        >
          <div class="card-header bg-danger bg-opacity-10 py-3 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-exclamation-triangle text-danger fs-5"></i>
              <div>
                <h6 class="mb-0 fw-bold text-danger">
                  ইম্পোর্ট ত্রুটি ও সংশোধনের বিবরণ ({{ importResult.failures.length }} টি সমস্যা চিহ্নিত)
                </h6>
                <small class="text-secondary">নিচের রো ও কলামগুলোর ডাটা সংশোধন করে পুনরায় আপলোড করুন</small>
              </div>
            </div>
            <span class="badge bg-danger fs-6 px-3 py-1.5">
              {{ importResult.skipped_count || importResult.failures.length }} Failed Rows
            </span>
          </div>

          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-hover table-striped mb-0 align-middle">
                <thead class="theme-bg text-white">
                  <tr>
                    <th class="text-center py-2.5" width="10%">Row # (রো)</th>
                    <th class="py-2.5" width="18%">{{ $t('Column / Field') }}</th>
                    <th class="py-2.5" width="22%">{{ $t('Submitted Value') }}</th>
                    <th class="py-2.5">{{ $t('Failure Reason & Suggestion') }}</th>
                  </tr>
                </thead>
                <tbody class="font-monospace small">
                  <tr v-for="(err, i) in importResult.failures" :key="i" class="error-row">
                    <td class="text-center fw-bold text-danger font-monospace">
                      <span class="badge bg-danger-soft text-danger border border-danger px-2">Row {{ err.row }}</span>
                    </td>
                    <td class="fw-bold text-dark">
                      <span class="badge bg-light text-dark border px-2 py-1">{{ err.column }}</span>
                    </td>
                    <td class="text-secondary text-truncate" style="max-width: 220px;">
                      <code class="text-dark bg-light px-1.5 py-0.5 rounded border">{{ err.value || 'N/A' }}</code>
                    </td>
                    <td class="text-danger font-sans-serif">
                      <i class="fas fa-times-circle me-1 text-danger"></i>
                      <span>{{ err.error }}</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- 📖 Instructions & Column Specifications Popup Modal -->
    <div
      v-if="showGuideModal"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0, 0, 0, 0.55); z-index: 1055;"
      @click.self="showGuideModal = false"
    >
      <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-3">
          <div class="modal-header theme-bg text-white py-3">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-book-open fs-5"></i>
              <h5 class="modal-title fw-bold mb-0">{{ $t('Bulk Item & Price Import Instructions & Column Guide') }}</h5>
            </div>
            <button type="button" class="btn-close btn-close-white" @click="showGuideModal = false"></button>
          </div>
          <div class="modal-body p-4">
            <div class="row g-3 mb-3">
              <div class="col-md-4">
                <div class="p-3 rounded-2 bg-light border-start border-primary border-4 h-100">
                  <div class="fw-bold text-primary mb-1"><i class="fas fa-1 me-1"></i> প্রোডাক্ট এক্সপোর্ট / স্যাম্পল</div>
                  <p class="small text-secondary mb-0">নতুন পণ্যের জন্য Sample (.XLSX/.CSV) ডাউনলোড করুন, অথবা পুরনো পণ্যের দাম পরিবর্তনের জন্য বাম পাশ থেকে ক্যাটাগরি/নাম দিয়ে খুঁজে Queue থেকে ডাউনলোড করুন।</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-2 bg-light border-start border-warning border-4 h-100">
                  <div class="fw-bold text-dark mb-1"><i class="fas fa-2 me-1 text-warning"></i> Excel-এ দাম ও তথ্য পরিবর্তন</div>
                  <p class="small text-secondary mb-0">Excel-এ কলামের হেডার পরিবর্তন না করে শুধু <code>retail_price</code>, <code>wholesale_price</code>, <code>purchase_price</code> বা স্পেসিফিকেশন এডিট করুন।</p>
                </div>
              </div>
              <div class="col-md-4">
                <div class="p-3 rounded-2 bg-light border-start border-success border-4 h-100">
                  <div class="fw-bold text-success mb-1"><i class="fas fa-3 me-1"></i> Preview ও Upsert আপলোড</div>
                  <p class="small text-secondary mb-0">ফাইল ড্রপ করে <strong>Upsert Mode</strong> চালু রাখুন এবং <strong>Preview</strong> দেখে <strong>Start Import</strong> করুন।</p>
                </div>
              </div>
            </div>

            <div class="table-responsive rounded border">
              <table class="table table-sm table-hover table-striped mb-0 text-start align-middle">
                <thead class="theme-bg text-white">
                  <tr>
                    <th class="py-2" width="22%">{{ $t('Column Name') }}</th>
                    <th class="py-2" width="14%">{{ $t('Status') }}</th>
                    <th class="py-2">{{ $t('Rules & Sample Value') }}</th>
                  </tr>
                </thead>
                <tbody class="small font-monospace">
                  <tr>
                    <td class="fw-bold text-primary">title</td>
                    <td><span class="badge bg-danger">{{ $t("Required") }}</span></td>
                    <td class="text-dark font-sans-serif">পণ্যের নাম। একই পণ্যের একাধিক ভ্যারিয়েন্টের জন্য পরের সারিতে একই নাম ও বারকোড দিয়ে আলাদা Color/Size দিন।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold text-success">retail_price</td>
                    <td><span class="badge bg-success">{{ $t("Price") }}</span></td>
                    <td class="text-dark font-sans-serif">খুচরা বিক্রয়মূল্য (সংখ্যা)। এটি <code>Item</code> এবং <code>ItemPrice</code> উভয়ে সেভ হবে।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold text-success">wholesale_price</td>
                    <td><span class="badge bg-success">{{ $t("Price") }}</span></td>
                    <td class="text-dark font-sans-serif">পাইকারি বিক্রয়মূল্য (সংখ্যা)। খালি থাকলে <code>retail_price</code> বসবে।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold text-success">purchase_price</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">ক্রয়মূল্য / ওপেনিং রেট (সংখ্যা, <code>opening_rate</code>-ও ব্যবহারযোগ্য)।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">mrp_price</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">সর্বোচ্চ খুচরা মূল্য (MRP)।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">category / brand / series</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">ক্যাটাগরি, ব্র্যান্ড ও সিরিজের নাম (না থাকলে স্বয়ংক্রিয়ভাবে নতুন এন্ট্রি তৈরি হবে)।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">barcode / sku / model_no</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">বারকোড (খালি রাখলে অটো জেনারেট হবে) ও <code>sku</code> / <code>model_no</code>। অ্যালফানিউমেরিক কোড অটো <code>sku</code>-তে সংরক্ষিত হয়।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">color / size</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Variant") }}</span></td>
                    <td class="text-dark font-sans-serif">কালার ও সাইজ। ভ্যারিয়েন্ট অনুযায়ী আলাদা Retail/Wholesale প্রাইস সেভ হয়।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">unit / opening_qty</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Stock") }}</span></td>
                    <td class="text-dark font-sans-serif">একক (<code>Pcs</code>, <code>Box</code>) ও প্রাথমিক স্টক পরিমাণ। Stock Transaction-এ এন্ট্রি হবে।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">reorder_level / is_serialized</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">লো-স্টক অ্যালার্ট এবং সিরিয়াল ট্র্যাকিং হলে <code>1</code>।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">warranty_type / warranty_period</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif"><code>none</code>, <code>warranty</code> বা <code>guarantee</code> এবং মেয়াদ (যেমনঃ <code>2 Years</code>)।</td>
                  </tr>
                  <tr>
                    <td class="fw-bold">description</td>
                    <td><span class="badge bg-info text-dark">{{ $t("Optional") }}</span></td>
                    <td class="text-dark font-sans-serif">পণ্যের সংক্ষিপ্ত বিবরণ বা স্পেসিফিকেশন।</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
          <div class="modal-footer bg-light py-2">
            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" @click="downloadSample('xlsx')">
              <i class="fas fa-file-excel text-success me-1"></i> {{ $t('Download Sample .XLSX') }}
            </button>
            <button type="button" class="btn btn-secondary btn-sm fw-semibold" @click="showGuideModal = false">
              {{ $t('Close') }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'BulkItemImport',
  data() {
    return {
      showGuideModal: false,
      categories: [],
      brands: [],
      seriesList: [],
      filters: {
        category_id: '',
        brand_id: '',
        series_id: '',
        price_filter: 'all',
        keyword: '',
      },
      foundItems: [],
      searchMeta: { total: 0, current_page: 1, last_page: 1 },
      isSearching: false,
      isAddingAll: false,
      isExporting: false,
      searchDebounceTimer: null,
      exportQueue: [],

      selectedFile: null,
      isDragging: false,
      isUploading: false,
      upsertMode: true,
      importResult: null,
    };
  },
  computed: {
    queuedIdsSet() {
      return new Set((this.exportQueue || []).map(q => q.id));
    },
    isPageAllQueued() {
      return this.foundItems.length > 0 && this.foundItems.every(it => this.queuedIdsSet.has(it.id));
    },
  },
  mounted() {
    this.loadFilterLookups();
    this.searchProducts(1);
    window.addEventListener('keydown', this.handleModalEsc);
  },
  beforeUnmount() {
    window.removeEventListener('keydown', this.handleModalEsc);
  },
  methods: {
    handleModalEsc(e) {
      if (e.key === 'Escape' && this.showGuideModal) {
        this.showGuideModal = false;
      }
    },
    formatPrice(v) {
      const f = parseFloat(v || 0);
      return isNaN(f) ? '0.00' : f.toFixed(2);
    },
    loadFilterLookups() {
      axios.get('getcategories/Item').then(res => {
        this.categories = Array.isArray(res.data) ? res.data : [];
      }).catch(() => {});
      this.loadBrands();
      this.loadSeries();
    },
    loadBrands(categoryId = '') {
      const url = categoryId ? `getbrands/${categoryId}` : 'getbrands';
      axios.get(url).then(res => {
        this.brands = Array.isArray(res.data) ? res.data : [];
      }).catch(() => {});
    },
    loadSeries(brandId = '') {
      const url = brandId ? `getseries/${brandId}` : 'getseries';
      axios.get(url).then(res => {
        this.seriesList = Array.isArray(res.data) ? res.data : [];
      }).catch(() => {});
    },
    onCategoryFilterChange() {
      this.filters.brand_id = '';
      this.filters.series_id = '';
      this.loadBrands(this.filters.category_id);
      this.searchProducts(1);
    },
    onBrandFilterChange() {
      this.filters.series_id = '';
      this.loadSeries(this.filters.brand_id);
      this.searchProducts(1);
    },
    debouncedSearch() {
      clearTimeout(this.searchDebounceTimer);
      this.searchDebounceTimer = setTimeout(() => {
        this.searchProducts(1);
      }, 300);
    },
    resetFilters() {
      this.filters = { category_id: '', brand_id: '', series_id: '', price_filter: 'all', keyword: '' };
      this.loadBrands();
      this.loadSeries();
      this.searchProducts(1);
    },
    searchProducts(page = 1) {
      this.isSearching = true;
      axios.get('bulkdataimport/search-items', {
        params: {
          ...this.filters,
          page,
          per_page: 25,
        },
      }).then(res => {
        this.foundItems = res.data?.items || [];
        this.searchMeta = {
          total: res.data?.total || 0,
          current_page: res.data?.current_page || 1,
          last_page: res.data?.last_page || 1,
        };
      }).catch(() => {
        this.foundItems = [];
      }).finally(() => {
        this.isSearching = false;
      });
    },
    isQueued(id) {
      return this.queuedIdsSet.has(id);
    },
    toggleQueueItem(item) {
      const idx = this.exportQueue.findIndex(q => q.id === item.id);
      if (idx >= 0) {
        this.exportQueue.splice(idx, 1);
      } else {
        this.exportQueue.push({ ...item });
      }
    },
    toggleSelectPage() {
      if (this.isPageAllQueued) {
        const pageIds = new Set(this.foundItems.map(i => i.id));
        this.exportQueue = this.exportQueue.filter(q => !pageIds.has(q.id));
      } else {
        this.foundItems.forEach(item => {
          if (!this.queuedIdsSet.has(item.id)) {
            this.exportQueue.push({ ...item });
          }
        });
      }
    },
    addAllFilteredToQueue() {
      this.isAddingAll = true;
      axios.get('bulkdataimport/search-items', {
        params: { ...this.filters, all_matching: 1 },
      }).then(res => {
        const items = res.data?.items || [];
        let addedCount = 0;
        items.forEach(item => {
          if (!this.queuedIdsSet.has(item.id)) {
            this.exportQueue.push({ ...item });
            addedCount++;
          }
        });
        if (typeof this.$toast === 'function') {
          this.$toast(`${addedCount} product(s) added to export queue.`, 'success');
        }
      }).finally(() => {
        this.isAddingAll = false;
      });
    },
    removeFromQueue(idx) {
      this.exportQueue.splice(idx, 1);
    },
    clearQueue() {
      this.exportQueue = [];
    },
    downloadBlobResponse(res, fallbackName) {
      const disposition = res.headers?.['content-disposition'] || '';
      const match = disposition.match(/filename[^;=\n]*=((['"]).*?\2|[^;\n]*)/);
      const filename = match && match[1] ? match[1].replace(/['"]/g, '') : fallbackName;
      const url = window.URL.createObjectURL(new Blob([res.data]));
      const link = document.createElement('a');
      link.href = url;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      window.URL.revokeObjectURL(url);
    },
    exportQueueFile(format = 'xlsx') {
      if (this.exportQueue.length === 0) return;
      this.isExporting = true;
      const itemIds = this.exportQueue.map(q => q.id);
      axios.post('bulkdataimport/export-items', { item_ids: itemIds, format }, { responseType: 'blob' })
        .then(res => {
          this.downloadBlobResponse(res, `qpos_custom_items_prices.${format}`);
          if (typeof this.$toast === 'function') {
            this.$toast(`Exported ${itemIds.length} product(s) as .${format.toUpperCase()}`, 'success');
          }
        })
        .catch(() => {
          if (typeof this.$toast === 'function') {
            this.$toast('Failed to export queued items.', 'error');
          }
        })
        .finally(() => {
          this.isExporting = false;
        });
    },
    exportFiltered(format = 'xlsx') {
      this.isExporting = true;
      axios.post('bulkdataimport/export-items', { ...this.filters, format }, { responseType: 'blob' })
        .then(res => {
          this.downloadBlobResponse(res, `qpos_filtered_items_prices.${format}`);
        })
        .catch(() => {
          if (typeof this.$toast === 'function') {
            this.$toast('Failed to export filtered items.', 'error');
          }
        })
        .finally(() => {
          this.isExporting = false;
        });
    },
    downloadSample(format = 'xlsx') {
      axios.get('bulkdataimport/export-items', { params: { mode: 'sample', format }, responseType: 'blob' })
        .then(res => {
          this.downloadBlobResponse(res, `item_price_import_sample.${format}`);
        })
        .catch(() => {
          const fallbackUrl = (this.$root.baseurl ? this.$root.baseurl + '/' : '/') + `admin/bulkdataimport/export-items?mode=sample&format=${format}`;
          window.open(fallbackUrl, '_blank');
        });
    },
    onFileSelected(e) {
      const file = e.target.files[0];
      this.validateAndSetFile(file);
    },
    handleFileDrop(e) {
      this.isDragging = false;
      const file = e.dataTransfer.files[0];
      this.validateAndSetFile(file);
    },
    validateAndSetFile(file) {
      if (!file) return;
      const ext = file.name.split('.').pop().toLowerCase();
      if (!['csv', 'xlsx', 'xls', 'txt'].includes(ext)) {
        if (typeof this.$toast === 'function') {
          this.$toast('Only .xlsx, .xls or .csv files are supported.', 'error');
        } else {
          alert('Only .xlsx, .xls or .csv files are supported.');
        }
        return;
      }
      this.selectedFile = file;
      this.importResult = null;
    },
    removeFile() {
      this.selectedFile = null;
      if (this.$refs.fileInput) {
        this.$refs.fileInput.value = '';
      }
    },
    formatFileSize(bytes) {
      if (!bytes) return '0 B';
      const k = 1024;
      const sizes = ['B', 'KB', 'MB', 'GB'];
      const i = Math.floor(Math.log(bytes) / Math.log(k));
      return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    },
    submitImport(isDryRun = false) {
      if (!this.selectedFile) return;

      const dryRun = isDryRun === true;
      this.isUploading = true;
      if (!dryRun) {
        this.importResult = null;
      }

      const formData = new FormData();
      formData.append('itemfile', this.selectedFile);
      formData.append('upsert', this.upsertMode ? '1' : '0');
      formData.append('dry_run', dryRun ? '1' : '0');

      axios.post('bulkdataimport/itemimport', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then(res => {
        this.importResult = res.data;
        if (res.data.success) {
          if (typeof this.$toast === 'function') {
            this.$toast(res.data.message || 'Items processed successfully!', dryRun ? 'info' : 'success');
          }
          if (!dryRun) {
            // Refresh live search results so updated prices show immediately
            this.searchProducts(this.searchMeta.current_page || 1);
          }
        } else if (typeof this.$toast === 'function') {
          this.$toast('Some rows had errors during import.', 'warning');
        }
      })
      .catch(err => {
        if (err.response && err.response.data) {
          this.importResult = err.response.data;
        } else {
          this.importResult = {
            success: false,
            message: 'Failed to upload file.',
            failures: [{
              row: 'General',
              column: 'Network/Server',
              value: this.selectedFile.name,
              error: err.message || 'Server returned an error.',
            }]
          };
        }
        if (typeof this.$toast === 'function') {
          this.$toast('Import failed with errors. Please check the table below.', 'error');
        }
      })
      .finally(() => {
        this.isUploading = false;
      });
    },
  },
};
</script>

<style scoped>
.item-import-container {
  font-family: inherit;
}

.theme-bg {
  background-color: rgb(17, 44, 70) !important;
}

.theme-text {
  color: rgb(17, 44, 70) !important;
}

.theme_search_btn {
  background-color: rgb(17, 44, 70) !important;
  color: #ffffff !important;
  border: 1px solid rgb(17, 44, 70) !important;
  font-weight: 600;
  transition: all 0.2s ease-in-out;
}

.theme_search_btn:hover {
  background-color: #1a3d61 !important;
  color: #ffffff !important;
}

.header-icon-box {
  width: 44px;
  height: 44px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.upload-dropzone {
  border: 2px dashed #cbd5e1;
  cursor: pointer;
  transition: all 0.2s ease-in-out;
}

.upload-dropzone:hover {
  border-color: rgb(17, 44, 70);
  background-color: #f8fafc !important;
}

.bg-primary-soft {
  background-color: rgba(17, 44, 70, 0.05) !important;
}

.bg-success-soft {
  background-color: rgba(25, 135, 84, 0.1) !important;
}

.bg-danger-soft {
  background-color: rgba(220, 53, 69, 0.1) !important;
}

.bg-info-soft {
  background-color: rgba(13, 202, 240, 0.12) !important;
}

.upload-icon-circle {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: #e2e8f0;
}

.font-sans-serif {
  font-family: system-ui, -apple-system, sans-serif !important;
}

.btn-xs {
  padding: 0.2rem 0.5rem;
  font-size: 0.75rem;
  line-height: 1.2;
}

.cursor-pointer {
  cursor: pointer;
}

.error-row:hover td {
  background-color: #fff1f2 !important;
}
</style>
