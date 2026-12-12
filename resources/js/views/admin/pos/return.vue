<template>
  <div class="container-fluid p-3">
    <!-- Top Header Card -->
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header bg-white py-3 border-0 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div>
          <h5 class="mb-0 fw-bold text-dark"><i class="fas fa-undo me-2 text-warning"></i>{{ $t('Sales Return Management') }}</h5>
          <small class="text-muted">{{ $t('Search previous invoice, select returned items, choose return reason, and process refund') }}</small>
        </div>
        <div class="d-flex align-items-center gap-2">
          <button
            type="button"
            class="btn btn-sm d-flex align-items-center gap-1 shadow-sm px-2.5 py-1 rounded-pill fw-bold border btn-outline-dark bg-white text-dark"
            @click="toggleLanguage"
            :title="$t('Select Language')"
          >
            <i class="fas fa-language fa-lg text-primary"></i>
            <span class="fw-bold">{{ $locale === 'bn' ? '🇧🇩 বাংলা' : ($locale === 'hi' ? '🇮🇳 हिन्दी' : ($locale === 'fr' ? '🇫🇷 FR' : ($locale === 'es' ? '🇪🇸 ES' : '🇺🇸 EN'))) }}</span>
          </button>
          <router-link to="/invoice" class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1 font-monospace">
            <i class="fas fa-file-invoice"></i> {{ $t('Invoices') }}
          </router-link>
          <router-link to="/pos" class="btn-pos-sale shadow-sm">
            <span>
              <i class="fas fa-cash-register"></i>
            </span>
            {{ $t('Back to POS') }}
          </router-link>
        </div>
      </div>

      <div class="card-body p-4 pt-1">
        <!-- Last Processed Return Credit / Result Banner -->
        <div v-if="lastReturnResult" class="alert border-success bg-success bg-opacity-10 shadow-sm mb-4 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
          <div>
            <div class="fw-bold text-success fs-6 mb-1">
              <i class="fas fa-check-circle me-1"></i> {{ $t('Return Processed:') }}
              <span class="font-monospace text-dark">{{ lastReturnResult.return_no }}</span>
              <span v-if="lastReturnResult.payslipno" class="badge bg-secondary ms-2 font-monospace">{{ lastReturnResult.payslipno }}</span>
            </div>
            <div class="small text-dark">
              {{ lastReturnResult.message }}
            </div>
            <div class="mt-1 d-flex flex-wrap gap-2 font-monospace small" v-if="lastReturnResult.remaining_credit > 0 || lastReturnResult.absorbed_amount > 0">
              <span class="badge bg-primary" v-if="lastReturnResult.remaining_credit > 0">
                {{ $t('Available Return Credit:') }} {{ $t('Tk.') }} {{ $bnNum(formatPrice(lastReturnResult.remaining_credit)) }}
              </span>
              <span class="badge bg-info text-dark" v-if="lastReturnResult.absorbed_amount > 0">
                {{ $t('Due Adjusted:') }} {{ $t('Tk.') }} {{ $bnNum(formatPrice(lastReturnResult.absorbed_amount)) }}
              </span>
            </div>
          </div>
          <div class="d-flex align-items-center gap-2">
            <router-link
              v-if="lastReturnResult.remaining_credit > 0"
              :to="{ path: '/pos', query: { return_no: lastReturnResult.return_no } }"
              class="btn btn-success fw-bold shadow-sm text-nowrap"
            >
              <i class="fas fa-exchange-alt me-1"></i> {{ $t('Proceed to Exchange in POS') }}
            </router-link>
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="lastReturnResult = null">
              {{ $t('Dismiss') }}
            </button>
          </div>
        </div>

        <!-- Invoice Search Bar -->
        <div class="row mb-4">
          <div class="col-md-7 mx-auto">
            <label class="form-label fw-bold text-muted small mb-1">
              <i class="fas fa-search me-1"></i>{{ $t('Search Invoice No / Customer Mobile') }}</label>
            <div class="search-box-wrapper d-flex align-items-stretch">
              <input
                type="text"
                class="form-control search-input"
                :placeholder="$t('e.g. POS-20260817-0001 or 017xxxxxxxx')"
                v-model="searchTerm"
                @keyup.enter="searchInvoice"
              >
              <button
                type="button"
                class="btn search-btn d-inline-flex align-items-center justify-content-center gap-2"
                @click="searchInvoice"
              >
                <i class="fas fa-search"></i> {{ $t('Search') }}
              </button>
            </div>
          </div>
        </div>

        <!-- Invoice Results List -->
        <div v-if="invoices.length > 0 && !selectedInvoice" class="row g-3 mb-4">
          <div class="col-12 d-flex justify-content-between align-items-center border-bottom pb-2">
            <h6 class="fw-bold text-dark mb-0">{{ $t('Matching Invoices found:') }} <span class="badge bg-primary">{{ $bnNum(invoices.length) }}</span></h6>
            <small class="text-muted">{{ $t('Click an invoice below to process return') }}</small>
          </div>
          <div v-for="inv in invoices" :key="inv.id" class="col-md-6">
            <div class="card border shadow-sm h-100 invoice-select-card cursor-pointer" @click="selectInvoice(inv)">
              <div class="card-body p-3 d-flex justify-content-between align-items-center">
                <div>
                  <h6 class="fw-bold text-primary font-monospace mb-1">{{ inv.invoice_no }}</h6>
                  <div class="small text-dark fw-bold mb-1">
                    <i class="fas fa-user me-1 text-muted"></i>{{ inv.client ? inv.client.name : $t('Walk-in Customer') }}
                    <span class="text-muted ms-1" v-if="inv.client && inv.client.mobile">({{ inv.client.mobile }})</span>
                  </div>
                  <small class="text-muted"><i class="far fa-calendar-alt me-1"></i>{{ $t('Date') }}: {{ inv.invoice_date }}</small>
                </div>
                <div class="text-end">
                  <div class="fw-bold text-success font-monospace fs-5">{{ $t('Tk.') }} {{ $bnNum(formatPrice(inv.amount)) }}</div>
                  <div v-if="inv.invoice_due > 0" class="small fw-bold text-danger font-monospace">
                    {{ $t('Due') }}: {{ $t('Tk.') }} {{ $bnNum(formatPrice(inv.invoice_due)) }}
                  </div>
                  <button type="button" class="btn btn-sm btn-primary mt-2 shadow-sm d-inline-flex align-items-center gap-1">
                    <i class="fas fa-arrow-right"></i> {{ $t('Select') }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Selected Invoice Return Processing Screen -->
        <div v-if="selectedInvoice" class="card border-0 shadow-sm mb-4">
          <div class="card-header text-white py-2 px-3 d-flex justify-content-between align-items-center" style="background-color: #112C47;">
            <div class="d-flex align-items-center gap-2">
              <i class="fas fa-file-invoice fs-5"></i>
              <span class="fw-bold fs-6">{{ $t('Selected Invoice:') }} {{ selectedInvoice.invoice_no }}</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-light d-flex align-items-center gap-1" @click="selectedInvoice = null">
              <i class="fas fa-exchange-alt"></i> {{ $t('Change Invoice') }}
            </button>
          </div>
          <div class="card-body p-3">
            <div class="row mb-3 p-3 bg-light rounded border g-2">
              <div class="col-md-4">
                <span class="text-muted small d-block">{{ $t('Customer:') }}</span>
                <strong class="text-dark">{{ selectedInvoice.client ? selectedInvoice.client.name : $t('Walk-in Customer') }}</strong>
                <span class="text-muted small ms-1" v-if="selectedInvoice.client && selectedInvoice.client.mobile">({{ selectedInvoice.client.mobile }})</span>
              </div>
              <div class="col-md-4">
                <span class="text-muted small d-block">{{ $t('Invoice Date:') }}</span>
                <strong class="text-dark">{{ selectedInvoice.invoice_date }}</strong>
              </div>
              <div class="col-md-4 text-md-end">
                <span class="text-muted small d-block">{{ $t('Total Invoice Amount:') }}</span>
                <span class="fw-bold text-success font-monospace fs-5">{{ $t('Tk.') }} {{ $bnNum(formatPrice(selectedInvoice.amount)) }}</span>
                <div v-if="selectedInvoice.invoice_due > 0" class="small fw-bold text-danger font-monospace mt-1">
                  {{ $t('Invoice Due:') }} {{ $t('Tk.') }} {{ $bnNum(formatPrice(selectedInvoice.invoice_due)) }}
                </div>
              </div>
            </div>

            <!-- Return Item Table with Sold, Returned & Max Returnable Validation -->
            <div class="table-responsive mb-3 border rounded">
              <table class="table table-bordered align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th width="4%" class="text-center">{{ $t('Select') }}</th>
                    <th>{{ $t('Item Title') }}</th>
                    <th>{{ $t('Color / Size') }}</th>
                    <th>{{ $t('Serial No') }}</th>
                    <th width="10%" class="text-center">{{ $t('Sold Qty') }}</th>
                    <th width="10%" class="text-center">{{ $t('Prev Return') }}</th>
                    <th width="11%" class="text-center">{{ $t('Returnable') }}</th>
                    <th width="12%" class="text-end">{{ $t('Unit Rate') }}</th>
                    <th width="13%" class="text-center">{{ $t('Return Qty') }}</th>
                    <th width="14%" class="text-end">{{ $t('Refund Amount') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in returnList" :key="idx" :class="{ 'table-secondary opacity-75': item.remaining_returnable_qty <= 0 }">
                    <td class="text-center">
                      <input
                        type="checkbox"
                        class="form-check-input"
                        v-model="item.selected"
                        :disabled="item.remaining_returnable_qty <= 0"
                        @change="onToggleItemSelect(item)"
                        style="transform: scale(1.2); cursor: pointer;"
                      >
                    </td>
                    <td>
                      <div class="fw-bold text-dark">{{ item.title }}</div>
                      <small class="text-muted font-monospace">{{ item.barcode }}</small>
                    </td>
                    <td>
                      <span class="badge bg-info text-dark me-1" v-if="item.color_title">{{ item.color_title }}</span>
                      <span class="badge bg-secondary" v-if="item.size_title">{{ item.size_title }}</span>
                      <span v-if="!item.color_title && !item.size_title" class="text-muted small">{{ $t('Standard') }}</span>
                    </td>
                    <td class="font-monospace small">{{ item.serial_no || 'N/A' }}</td>
                    <td class="text-center font-monospace fw-bold">{{ $bnNum(item.sold_qty) }}</td>
                    <td class="text-center font-monospace">
                      <span class="badge bg-warning text-dark" v-if="item.already_returned_qty > 0">{{ $bnNum(item.already_returned_qty) }} {{ $t('Returned') }}</span>
                      <span class="text-muted" v-else>{{ $bnNum('0') }}</span>
                    </td>
                    <td class="text-center font-monospace">
                      <span class="badge bg-success" v-if="item.remaining_returnable_qty > 0">{{ $bnNum(item.remaining_returnable_qty) }} {{ $t('Pcs') }}</span>
                      <span class="badge bg-danger" v-else>{{ $t('Fully Returned') }}</span>
                    </td>
                    <td class="text-end font-monospace">{{ $t('Tk.') }} {{ $bnNum(formatPrice(item.rate)) }}</td>
                    <td>
                      <input
                        type="number"
                        min="0"
                        :max="item.remaining_returnable_qty"
                        class="form-control form-control-sm text-center fw-bold"
                        :class="{ 'border-danger': item.return_qty > item.remaining_returnable_qty }"
                        v-model.number="item.return_qty"
                        :disabled="!item.selected || item.remaining_returnable_qty <= 0"
                        @input="onReturnQtyInput(item)"
                        @change="onReturnQtyInput(item)"
                      >
                    </td>
                    <td class="text-end font-monospace fw-bold text-danger">
                      {{ $t('Tk.') }} {{ $bnNum(formatPrice(item.selected ? (item.return_qty * item.rate) : 0)) }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Return Configuration & Refund Payment Section -->
            <div class="card border mb-3 bg-white shadow-sm">
              <div class="card-body p-3">
                <div class="row g-3">
                  <!-- Return Reason Selection (Radio Pill Cards) -->
                  <div class="col-12">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                      <label class="form-label fw-bold small text-dark mb-0">
                        <i class="fas fa-tasks me-1 text-primary"></i> {{ $t('Return Reason') }}:
                      </label>
                      <span v-if="return_reason === 'Client request'" class="badge bg-success px-2 py-1 shadow-sm">
                        <i class="fas fa-check-circle me-1"></i> {{ $t('Item will be restocked directly (Stock In)') }}
                      </span>
                      <span v-else-if="return_reason === 'Wastage'" class="badge bg-danger px-2 py-1 shadow-sm">
                        <i class="fas fa-exclamation-triangle me-1"></i> {{ $t('Recorded as wastage, will not be added to stock') }}
                      </span>
                      <span v-else-if="return_reason === 'Date Expaired'" class="badge bg-warning text-dark px-2 py-1 shadow-sm">
                        <i class="fas fa-calendar-times me-1"></i> {{ $t('Recorded as expired wastage, will not be added to stock') }}
                      </span>
                    </div>
                    
                    <div class="row g-2">
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border cursor-pointer h-100" :class="{ 'active border-primary bg-primary-subtle': return_reason === 'Client request' }">
                          <input type="radio" class="form-check-input me-2 mt-0" value="Client request" v-model="return_reason">
                          <div>
                            <div class="fw-bold text-dark small"><i class="fas fa-user-check me-1 text-primary"></i> 1. {{ $t('Client request') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;">{{ $t('Good item - Restocked into inventory') }}</small>
                          </div>
                        </label>
                      </div>
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border cursor-pointer h-100" :class="{ 'active border-danger bg-danger-subtle': return_reason === 'Wastage' }">
                          <input type="radio" class="form-check-input me-2 mt-0" value="Wastage" v-model="return_reason">
                          <div>
                            <div class="fw-bold text-danger small"><i class="fas fa-trash-alt me-1 text-danger"></i> 2. {{ $t('Wastage') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;">{{ $t('Damaged/Broken - Recorded as wastage, not restocked') }}</small>
                          </div>
                        </label>
                      </div>
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border cursor-pointer h-100" :class="{ 'active border-warning bg-warning-subtle': return_reason === 'Date Expaired' }">
                          <input type="radio" class="form-check-input me-2 mt-0" value="Date Expaired" v-model="return_reason">
                          <div>
                            <div class="fw-bold text-dark small"><i class="fas fa-calendar-times me-1 text-warning"></i> 3. {{ $t('Date Expaired') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;">{{ $t('Expired - Recorded as wastage, not restocked') }}</small>
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>

                  <!-- Settlement Mode Selector -->
                  <div class="col-12 mt-2">
                    <label class="form-label fw-bold small text-muted mb-1">
                      <i class="fas fa-hand-holding-usd me-1 text-primary"></i>{{ $t('Return Settlement Option:') }}
                    </label>
                    <div class="row g-2">
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border cursor-pointer h-100" :class="{ 'active border-success bg-success-subtle': settlement_type === 'credit' }">
                          <input type="radio" class="form-check-input me-2 mt-0" value="credit" v-model="settlement_type">
                          <div>
                            <div class="fw-bold text-success small"><i class="fas fa-exchange-alt me-1"></i> 1. {{ $t('Adjust in New Invoice / Exchange') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;">{{ $t('Hold refund as Return Credit for New POS Sale or Payment') }}</small>
                          </div>
                        </label>
                      </div>
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border cursor-pointer h-100" :class="{ 'active border-primary bg-primary-subtle': settlement_type === 'refund' }">
                          <input type="radio" class="form-check-input me-2 mt-0" value="refund" v-model="settlement_type">
                          <div>
                            <div class="fw-bold text-primary small"><i class="fas fa-money-bill-wave me-1"></i> 2. {{ $t('Instant Cash / Bank Refund') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;">{{ $t('Refund money immediately via Payment & Cash/Bank') }}</small>
                          </div>
                        </label>
                      </div>
                      <div class="col-md-4">
                        <label class="return-reason-card d-flex align-items-center p-2 rounded border h-100"
                          :class="[
                            { 'active border-info bg-info-subtle': settlement_type === 'due_adjusted' },
                            (selectedInvoice && selectedInvoice.invoice_due > 0) ? 'cursor-pointer' : 'opacity-50'
                          ]">
                          <input type="radio" class="form-check-input me-2 mt-0" value="due_adjusted" v-model="settlement_type"
                            :disabled="!selectedInvoice || !(selectedInvoice.invoice_due > 0)">
                          <div>
                            <div class="fw-bold text-info small"><i class="fas fa-balance-scale me-1"></i> 3. {{ $t('Adjust Against Invoice Due') }}</div>
                            <small class="text-muted d-block" style="font-size: 11px;" v-if="selectedInvoice && selectedInvoice.invoice_due > 0">
                              {{ $t('Reduce invoice due') }} (৳ {{ $bnNum(formatPrice(selectedInvoice.invoice_due)) }})
                            </small>
                            <small class="text-muted d-block" style="font-size: 11px;" v-else>
                              {{ $t('No due on this invoice') }}
                            </small>
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>

                  <!-- Refund Method (Only when Instant Refund is chosen) -->
                  <div class="col-md-3" v-if="settlement_type === 'refund'">
                    <label class="form-label fw-bold small text-muted mb-1">
                      <i class="fas fa-wallet me-1 text-primary"></i>{{ $t('Refund Method') }}</label>
                    <select class="form-select form-select-sm font-monospace fw-bold" v-model="payment_method">
                      <option value="Cash">{{ $t('Cash') }}</option>
                      <option value="bKash">{{ $t('bKash') }}</option>
                      <option value="Nagad">{{ $t('Nagad') }}</option>
                      <option value="Rocket">{{ $t('Rocket') }}</option>
                      <option value="Bank">{{ $t('Bank Transfer') }}</option>
                    </select>
                  </div>

                  <!-- TrxID / Reference No -->
                  <div class="col-md-3" v-if="settlement_type === 'refund' && payment_method !== 'Cash'">
                    <label class="form-label fw-bold small text-muted mb-1">
                      <i class="fas fa-hashtag me-1 text-info"></i> {{ $t('TrxID / Reference No') }}
                    </label>
                    <input
                      type="text"
                      class="form-control form-control-sm font-monospace"
                      :placeholder="$t('e.g. TRX893242')"
                      v-model="trxid"
                    >
                  </div>

                  <!-- Return Note Textarea -->
                  <div :class="settlement_type === 'refund' ? (payment_method !== 'Cash' ? 'col-md-6' : 'col-md-9') : 'col-12'">
                    <label class="form-label fw-bold small text-muted mb-1">
                      <i class="fas fa-comment-alt me-1 text-secondary"></i>{{ $t('Return Note / Remarks') }}</label>
                    <textarea
                      class="form-control form-control-sm"
                      rows="2"
                      :placeholder="$t('Enter any additional return notes or remarks...')"
                      v-model="return_note"
                    ></textarea>
                  </div>
                </div>
              </div>
            </div>

            <!-- Total Refund Summary & Action Buttons -->
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-center p-3 bg-light border rounded gap-3">
              <div class="d-flex align-items-center gap-2">
                <span class="fw-bold fs-5 text-dark">{{ $t('Total Refund Amount:') }}</span>
                <span class="fw-bold fs-4 text-danger font-monospace">{{ $t('Tk.') }} {{ $bnNum(formatPrice(totalRefundAmount)) }}</span>
              </div>
              <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4 fw-bold" @click="selectedInvoice = null">
                  <i class="fas fa-times me-1"></i> {{ $t('Cancel') }}
                </button>
                <button type="button" class="btn px-4 py-2 fw-bold shadow-sm d-flex align-items-center gap-2"
                  :class="settlement_type === 'credit' ? 'btn-success' : (settlement_type === 'due_adjusted' ? 'btn-info text-white' : 'btn-danger')"
                  @click="submitReturn" :disabled="totalRefundAmount <= 0 || isSubmitting">
                  <i class="fas fa-check-circle"></i>
                  <span>{{ isSubmitting ? $t('Processing...') : (settlement_type === 'credit' ? $t('Save Return Credit & Get Exchange Slip') : (settlement_type === 'due_adjusted' ? $t('Adjust Against Invoice Due') : $t('Process Sales Return & Record Refund'))) }}</span>
                </button>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </div>
</template>

<script>
export default {
  data() {
    return {
      searchTerm: '',
      invoices: [],
      selectedInvoice: null,
      returnList: [],
      isSubmitting: false,
      return_reason: 'Client request',
      settlement_type: 'credit',
      payment_method: 'Cash',
      trxid: '',
      return_note: '',
      lastReturnResult: null,
    };
  },
  computed: {
    totalRefundAmount() {
      return this.returnList.reduce((sum, item) => {
        if (item.selected && item.return_qty > 0) {
          return sum + (floatval(item.return_qty) * floatval(item.rate));
        }
        return sum;
      }, 0);
    }
  },
  methods: {
    formatPrice(val) {
      const f = parseFloat(val);
      return isNaN(f) ? '0.00' : f.toFixed(2);
    },
    searchInvoice() {
      if (!this.searchTerm || this.searchTerm.trim() === '') return;
      axios.get('pos/search-invoices-return', { params: { term: this.searchTerm.trim() } })
        .then(res => {
          this.invoices = res.data || [];
          this.selectedInvoice = null;
          if (this.invoices.length === 0) {
            this.$toast('No matching invoice found', 'warning');
          }
        });
    },
    selectInvoice(inv) {
      this.selectedInvoice = inv;
      this.return_reason = 'Client request';
      this.settlement_type = (inv && floatval(inv.invoice_due) > 0) ? 'due_adjusted' : 'credit';
      this.payment_method = 'Cash';
      this.trxid = '';
      this.return_note = '';
      this.returnList = (inv.details || []).map(d => {
        const soldQty = floatval(d.qty);
        const alreadyReturned = floatval(d.already_returned_qty || 0);
        const maxReturnable = d.remaining_returnable_qty !== undefined ? floatval(d.remaining_returnable_qty) : Math.max(0, soldQty - alreadyReturned);

        return {
          invoice_detail_id: d.id,
          item_id: d.item_id,
          title: d.item ? d.item.title : 'Item',
          barcode: d.item ? d.item.barcode : '',
          color_id: d.color_id,
          color_title: d.color ? d.color.title : null,
          size_id: d.size_id,
          size_title: d.size ? d.size.title : null,
          serial_no: d.serial_no,
          sold_qty: soldQty,
          already_returned_qty: alreadyReturned,
          remaining_returnable_qty: maxReturnable,
          rate: floatval(d.amount),
          return_qty: 0,
          selected: false,
        };
      });
    },
    onToggleItemSelect(item) {
      if (item.selected) {
        if (item.return_qty <= 0) {
          item.return_qty = item.remaining_returnable_qty;
        }
      } else {
        item.return_qty = 0;
      }
    },
    onReturnQtyInput(item) {
      let qty = floatval(item.return_qty);
      if (isNaN(qty) || qty < 0) {
        item.return_qty = 0;
        return;
      }

      if (qty > item.remaining_returnable_qty) {
        this.$toast(`সর্বোচ্চ ফেরতযোগ্য পরিমাণ ${item.remaining_returnable_qty}! ক্রয়কৃত বা অবশিষ্ট পরিমাণের চেয়ে বেশি ফেরত দেওয়া সম্ভব নয়।`, 'warning');
        item.return_qty = item.remaining_returnable_qty;
      }
    },
    submitReturn() {
      // Validate item selections and quantities
      const selectedItems = this.returnList.filter(i => i.selected);

      if (selectedItems.length === 0) {
        this.$toast('Please select at least one item to return', 'warning');
        return;
      }

      for (const item of selectedItems) {
        const qty = floatval(item.return_qty);
        if (qty <= 0) {
          this.$toast(`'${item.title}' পণ্যের জন্য ফেরত পরিমাণ ১ বা তার বেশি হতে হবে`, 'warning');
          return;
        }
        if (qty > item.remaining_returnable_qty) {
          this.$toast(`ভুল পরিমাণ! '${item.title}' পণ্যের ফেরতযোগ্য সর্বোচ্চ পরিমাণ ${item.remaining_returnable_qty}`, 'danger');
          item.return_qty = item.remaining_returnable_qty;
          return;
        }
      }

      if (this.totalRefundAmount <= 0) {
        this.$toast('Please specify a valid return quantity', 'warning');
        return;
      }

      const returnItems = selectedItems.map(i => ({
        item_id: i.item_id,
        color_id: i.color_id,
        size_id: i.size_id,
        qty: floatval(i.return_qty),
        rate: floatval(i.rate),
      }));

      this.isSubmitting = true;

      axios.post('pos/process-return', {
        invoice_id: this.selectedInvoice.id,
        return_items: returnItems,
        return_reason: this.return_reason,
        settlement_type: this.settlement_type,
        payment_method: this.payment_method,
        mbanking_type: ['bKash', 'Nagad', 'Rocket'].includes(this.payment_method) ? this.payment_method : null,
        trxid: this.trxid,
        note: this.return_note,
      })
      .then(res => {
        this.isSubmitting = false;
        if (res.data && res.data.success) {
          const payslip = res.data.payslipno ? ` (Payslip: ${res.data.payslipno})` : '';
          this.$toast((res.data.message || 'Sales return processed successfully!') + payslip, 'success');
          this.lastReturnResult = res.data;
          this.selectedInvoice = null;
          this.invoices = [];
          this.searchTerm = '';
          this.return_reason = 'Client request';
          this.settlement_type = 'credit';
          this.payment_method = 'Cash';
          this.trxid = '';
          this.return_note = '';
        }
      })
      .catch(err => {
        this.isSubmitting = false;
        this.$toast(err.response?.data?.exception || err.response?.data?.message || 'Failed to process return', 'danger');
      });
    }
  }
};

function floatval(val) {
  const f = parseFloat(val);
  return isNaN(f) ? 0 : f;
}
</script>

<style scoped>
.search-box-wrapper {
  position: relative;
  display: flex;
  width: 100%;
  border-radius: 8px;
  box-shadow: 0 2px 8px rgba(17, 44, 71, 0.08);
}

.search-input {
  height: 44px !important;
  border-radius: 8px 0 0 8px !important;
  border: 1.5px solid #112C47 !important;
  border-right: none !important;
  font-size: 15px !important;
  font-weight: 600;
  padding: 0 16px !important;
  flex: 1;
  color: #112C47 !important;
}

.search-input:focus {
  border-color: #112C47 !important;
  box-shadow: none !important;
}

.search-btn {
  height: 44px !important;
  border-radius: 0 8px 8px 0 !important;
  background-color: #112C47 !important;
  border: 1.5px solid #112C47 !important;
  color: #ffffff !important;
  font-weight: 700;
  font-size: 14px;
  padding: 0 26px !important;
  white-space: nowrap;
  transition: all 0.2s ease-in-out;
}

.search-btn:hover {
  background-color: #1a3d61 !important;
  border-color: #1a3d61 !important;
  color: #ffffff !important;
}

.invoice-select-card {
  transition: all 0.2s ease-in-out;
}
.invoice-select-card:hover {
  border-color: #112C47 !important;
  box-shadow: 0 4px 12px rgba(17, 44, 71, 0.15) !important;
  transform: translateY(-2px);
}
.btn-pos-sale {
  background-color: #112C47;
  color: #ffffff;
  border-radius: 50px;
  font-size: 13px;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  padding: 3px 16px 3px 4px;
  text-decoration: none;
  box-shadow: 0 2px 5px rgba(17, 44, 71, 0.2);
  transition: all 0.2s ease-in-out;
}
.btn-pos-sale span {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background-color: #ffffff;
  color: #112C47;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-right: 8px;
  font-size: 13px;
}
.btn-pos-sale:hover {
  background-color: #1a3d61;
  color: #ffffff;
  transform: translateY(-1px);
}

.return-reason-card {
  transition: all 0.2s ease-in-out;
  border-width: 1.5px !important;
  user-select: none;
}
.return-reason-card:hover {
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
}
.return-reason-card.active {
  box-shadow: 0 2px 8px rgba(17, 44, 71, 0.12);
}
.bg-primary-subtle {
  background-color: rgba(17, 44, 71, 0.06) !important;
}
.bg-danger-subtle {
  background-color: rgba(220, 53, 69, 0.08) !important;
}
.bg-warning-subtle {
  background-color: rgba(255, 193, 7, 0.12) !important;
}
</style>

