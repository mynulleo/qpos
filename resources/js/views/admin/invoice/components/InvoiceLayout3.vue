<template>
    <div class="layout-compact invoice-box bg-white p-2 p-md-3 shadow-sm">
        <!-- ⭐️ LAYOUT 3: Compact Executive (কমপ্যাক্ট এক্সিকিউটিভ) -->
        
        <!-- Centered Header -->
        <div class="org-header-section text-center border-bottom border-dark pb-2 mb-2"
             :style="{ 
                 visibility: showHeaderInfo ? 'visible' : 'hidden', 
                 minHeight: '95px' 
             }">
            <div v-if="storeLogo" class="d-flex justify-content-center mb-1">
                <img :src="storeLogo" alt="Store Logo" class="img-fluid" style="max-height: 44px; max-width: 125px; object-fit: contain;" />
            </div>
            <h3 class="fw-bold text-black text-uppercase mb-0" style="font-size: 16px; line-height: 1.2; color: #000000 !important;">{{ currentSite.title || 'QPOS STORE' }}</h3>
            <p class="mb-0 text-black fw-medium" style="font-size: 9.5px; line-height: 1.25; color: #000000 !important;">{{ currentSite.address }}</p>
            <p class="mb-0 text-black fw-medium" style="font-size: 9.5px; line-height: 1.25; color: #000000 !important;">
                {{ $t('Phone:') }} {{ currentSite.mobile1 }} <span v-if="currentSite.mobile2">/ {{ currentSite.mobile2 }}</span> | {{ $t('Email:') }} {{ currentSite.contact_email || currentSite.email }}
                <span v-if="currentSite.bin_no || currentSite.vat_no"> | {{ $t('BIN / VAT:') }} {{ currentSite.bin_no || currentSite.vat_no }}</span>
            </p>
            <div v-if="orgMemberships && orgMemberships.length > 0" class="d-flex justify-content-center align-items-center gap-2 mt-1">
                <span class="text-uppercase fw-bold text-black me-1" style="font-size: 9px; letter-spacing: 0.5px; color: #000000 !important;">{{ $t('Member of:') }}</span>
                <template v-for="(m, mIdx) in orgMemberships" :key="mIdx">
                    <img v-if="m.logo || m.logo_url" 
                         :src="m.logo_url || m.logo" 
                         :alt="m.org_name || 'Organization Logo'"
                         :title="m.org_name"
                         style="max-height: 28px; max-width: 65px; object-fit: contain;" />
                    <span v-else class="badge bg-white text-black border border-dark font-monospace" style="font-size: 9px; padding: 2px 5px; color: #000000 !important;">{{ m.org_name }}</span>
                </template>
            </div>
        </div>

        <div class="text-center my-2">
            <h2 class="text-uppercase text-black fw-bold mb-0" style="font-size: 22px; font-weight: 900; letter-spacing: 4px; color: #000000 !important; line-height: 1.1;">
                {{ $t('INVOICE') }}
            </h2>
        </div>

        <!-- 4-Quadrant Info Table (Status removed, Sold By added) -->
        <table class="table table-sm table-bordered border-dark mb-2" style="font-size: 10.5px; color: #000000 !important;">
            <tbody>
                <tr style="color: #000000 !important;">
                    <td width="33%" class="text-black" style="padding: 3px 6px; color: #000000 !important;"><strong>{{ $t('Invoice No:') }}</strong> <span class="font-monospace fw-bold" style="color: #000000 !important;">#{{ data.invoice_no }}</span></td>
                    <td width="33%" class="text-black" style="padding: 3px 6px; color: #000000 !important;"><strong>{{ $t('Date:') }}</strong> <span class="text-nowrap" style="white-space: nowrap !important; color: #000000 !important;">{{ data.invoice_date }}</span></td>
                    <td width="34%" class="text-black" style="padding: 3px 6px; color: #000000 !important;">
                        <strong>{{ $t('Sold By:') }}</strong> <span class="fw-semibold" style="color: #000000 !important;">{{ getSellerName(data) }}</span>
                        <span v-if="getSellerId(data)" class="ms-1">(ID: {{ getSellerId(data) }})</span>
                    </td>
                </tr>
                <tr style="color: #000000 !important;">
                    <td colspan="2" style="padding: 3px 6px; color: #000000 !important;">
                        <strong>{{ $t('Customer:') }}</strong> {{ data.client?.name || $t('Walk-in Customer') }}
                        <span v-if="data.client?.mobile" class="ms-1 text-black" style="color: #000000 !important;">({{ data.client.mobile }})</span>
                    </td>
                    <td style="padding: 3px 6px; color: #000000 !important;">
                        <strong>{{ $t('Address:') }}</strong> {{ data.delivery_address || (data.client?.address || 'N/A') }}
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Items Table -->
        <table class="table table-sm table-bordered border-dark align-middle mb-2" style="font-size: 10.5px; width: 100%;">
            <thead class="border-dark" style="background-color: transparent !important; color: #000000 !important; border-bottom: 1px solid #000000 !important;">
                <tr style="background-color: transparent !important;">
                    <th width="4%" class="text-center text-black fw-bold" style="background-color: transparent !important; color: #000000 !important; padding: 6px 4px; font-size: 13px; font-weight: 900; letter-spacing: 0.2px;">{{ $t('SL') }}</th>
                    <th width="48%" class="text-black fw-bold" style="background-color: transparent !important; color: #000000 !important; padding: 6px 6px; font-size: 13px; font-weight: 900; letter-spacing: 0.2px;">{{ $t('Item Description & Specifications') }}</th>
                    <th width="10%" class="text-center text-black text-nowrap fw-bold" style="background-color: transparent !important; color: #000000 !important; padding: 6px 4px; font-size: 13px; font-weight: 900; letter-spacing: 0.2px; white-space: nowrap !important;">{{ $t('Qty') }}</th>
                    <th width="19%" class="text-end text-black text-nowrap fw-bold" style="background-color: transparent !important; color: #000000 !important; padding: 6px 6px; font-size: 13px; font-weight: 900; letter-spacing: 0.2px; white-space: nowrap !important;">{{ $t('Unit Price') }}</th>
                    <th width="19%" class="text-end text-black text-nowrap fw-bold" style="background-color: transparent !important; color: #000000 !important; padding: 6px 6px; font-size: 13px; font-weight: 900; letter-spacing: 0.2px; white-space: nowrap !important;">{{ $t('Total Price') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(invd, index) in getItemList(data)" :key="index" style="color: #000000 !important;">
                    <td class="text-center text-black fw-bold" style="padding: 4px 4px; color: #000000 !important;">{{ index + 1 }}</td>
                    <td style="padding: 4px 6px; color: #000000 !important; word-break: break-word;">
                        <div class="fw-bold text-black" style="font-size: 11px; line-height: 1.25; color: #000000 !important;">{{ getItemTitle(invd) }}</div>
                        <!-- ⭐️ Specifications -->
                        <div class="d-flex flex-wrap gap-1 mt-1" v-if="getItemSpecs(invd).length > 0">
                            <span v-for="(spec, sIdx) in getItemSpecs(invd)" :key="sIdx" 
                                  style="background: #f8fafc; border: 1px solid #000000; border-radius: 2px; padding: 1px 4px; font-size: 9px; color: #000; display: inline-block;">
                                <strong>{{ $t(spec.label) }}:</strong> {{ spec.value }}
                            </span>
                        </div>
                        <!-- ⭐️ All Serial Numbers (S/N) starting directly next to S/N: -->
                        <div v-if="getItemSerials(invd).length > 0" class="text-black mt-1" style="font-size: 10.5px; line-height: 1.35; color: #000000 !important; word-break: break-word;">
                            <span class="font-monospace text-black fw-bold" style="font-size: 10.5px; color: #000000 !important;"><strong style="font-weight: 800; color: #000000 !important;">{{ $t('S/N:') }} </strong>{{ getItemSerials(invd).join(', ') }}</span>
                        </div>
                    </td>
                    <td class="text-center font-monospace fw-bold text-nowrap text-black" style="padding: 4px 4px; white-space: nowrap !important; font-size: 11px; color: #000000 !important;">{{ formatQty(invd.qty) }}</td>
                    <td class="text-end font-monospace text-nowrap text-black fw-semibold" style="padding: 4px 6px; white-space: nowrap !important; font-size: 10.5px; color: #000000 !important;">৳ {{ formatPrice(invd.amount) }}</td>
                    <td class="text-end font-monospace fw-bold text-black text-nowrap" style="padding: 4px 6px; white-space: nowrap !important; font-size: 11px; color: #000000 !important;">৳ {{ formatPrice(invd.total_amount || (invd.qty * invd.amount)) }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Financial Summary Row (In Words & Bank on Left, Calculations on Right) -->
        <div class="row g-2 mb-2 align-items-stretch">
            <!-- Left Side: In Words at Top & Bank Details at Bottom -->
            <div class="col-6 d-flex flex-column justify-content-between">
                <!-- In Words (Clean, Outside Box Borders) -->
                <div class="py-1 mb-1" style="font-size: 10.5px; line-height: 1.35; color: #000000 !important;">
                    <strong style="color: #000000 !important; font-weight: 800;">{{ $t('In Words:') }}</strong> 
                    <span style="color: #000000 !important;">{{ numberToWords(data.amount) }}</span>
                </div>
                
                <!-- Bank Details directly below In Words / at bottom -->
                <div v-if="currentSite?.bank_name" class="p-2 bg-white rounded border border-dark mt-auto" style="font-size: 9.5px; color: #000000 !important; line-height: 1.35; border-left: 3px solid #000000 !important;">
                    <strong style="color: #000000 !important; font-weight: 800;"><i class="fas fa-university me-1 text-black"></i>{{ $t('Bank Details:') }}</strong> 
                    <div class="font-monospace fw-bold text-black" style="font-size: 9.5px; color: #000000 !important;">
                        {{ $t('Bank:') }} {{ currentSite.bank_name }} <span v-if="currentSite.branch_name">({{ currentSite.branch_name }})</span>
                    </div>
                    <div class="font-monospace fw-bold text-black" style="font-size: 9.5px; color: #000000 !important;">
                        {{ $t('A/C No:') }} {{ currentSite.account_number }}
                    </div>
                </div>
            </div>

            <!-- Right Side: Financial Calculation Table -->
            <div class="col-6">
                <table class="table table-sm table-bordered border-dark mb-0" style="font-size: 10px; width: 100% !important; color: #000000 !important; background: transparent !important;">
                    <tbody>
                        <tr style="background: transparent !important;">
                            <td class="text-nowrap text-black fw-bold" style="padding: 3px 5px; width: 52%; white-space: nowrap !important; color: #000000 !important;">{{ $t('Subtotal:') }}</td>
                            <td class="text-end font-monospace text-black fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important; color: #000000 !important;">৳ {{ formatPrice(data.original_amount) }}</td>
                        </tr>
                        <tr v-if="data.discount > 0" style="background: transparent !important;">
                            <td class="text-danger text-nowrap fw-bold" style="padding: 3px 5px; width: 52%; white-space: nowrap !important;">{{ $t('Discount:') }}</td>
                            <td class="text-end font-monospace text-danger fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important;">- ৳ {{ formatPrice(data.discount) }}</td>
                        </tr>
                        <tr v-if="data.vat > 0" style="background: transparent !important;">
                            <td class="text-nowrap text-black fw-bold" style="padding: 3px 5px; width: 52%; white-space: nowrap !important; color: #000000 !important;">{{ $t('VAT / Tax:') }}</td>
                            <td class="text-end font-monospace text-nowrap text-black fw-bold" style="padding: 3px 5px; width: 48%; white-space: nowrap !important;">৳ {{ formatPrice(data.vat) }}</td>
                        </tr>
                        <tr style="background: transparent !important; border-top: 1px solid #000000 !important; border-bottom: 1px solid #000000 !important;">
                            <td style="font-weight: 900; color: #000000 !important; padding: 5px 5px; width: 52%; font-size: 12.5px; white-space: nowrap !important; background: transparent !important;" class="text-nowrap">{{ $t('Net Total Payable:') }}</td>
                            <td class="text-end font-monospace text-nowrap" style="font-weight: 900; color: #000000 !important; padding: 5px 5px; width: 48%; font-size: 13px; white-space: nowrap !important; background: transparent !important;">৳ {{ formatPrice(data.amount) }}</td>
                        </tr>
                        <tr v-if="data.return_adjusted_amount > 0" style="background: transparent !important;">
                            <td class="text-success fw-bold text-nowrap" style="padding: 3px 5px; width: 52%; white-space: nowrap !important; color: #16a34a !important;">{{ $t('Return Credit Adjusted:') }}</td>
                            <td class="text-end font-monospace text-success fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important; color: #16a34a !important;">- ৳ {{ formatPrice(data.return_adjusted_amount) }}</td>
                        </tr>
                        <tr style="background: transparent !important;">
                            <td class="text-black fw-bold text-nowrap" style="padding: 3px 5px; width: 52%; white-space: nowrap !important; color: #000000 !important;">{{ $t('Paid Amount:') }}</td>
                            <td class="text-end font-monospace text-black fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important;">৳ {{ formatPrice(data.paid_amount) }}</td>
                        </tr>
                        <tr v-if="data.due_amount > 0" style="background: transparent !important;">
                            <td class="text-danger fw-bold text-nowrap" style="padding: 3px 5px; width: 52%; white-space: nowrap !important;">{{ $t('Balance Due:') }}</td>
                            <td class="text-end font-monospace text-danger fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important;">৳ {{ formatPrice(data.due_amount) }}</td>
                        </tr>
                        <tr v-if="data.previous_due > 0" style="background: transparent !important;">
                            <td class="text-black fw-bold text-nowrap" style="padding: 3px 5px; width: 52%; white-space: nowrap !important; color: #000000 !important;">{{ $t('Previous Due:') }}</td>
                            <td class="text-end font-monospace text-black fw-bold text-nowrap" style="padding: 3px 5px; width: 48%; white-space: nowrap !important;">৳ {{ formatPrice(data.previous_due) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 📜 Terms & Conditions (Full Width with Light Separator Line & Vertical List) -->
        <div class="row g-2 mt-3 mb-3">
            <div class="col-12">
                <div class="pt-2" style="border-top: 1px solid #94a3b8 !important; font-size: 10px; color: #000000 !important; line-height: 1.45;">
                    <strong class="text-black d-block mb-1" style="font-size: 10px; font-weight: 800; color: #000000 !important;">{{ $t('Terms & Conditions:') }}</strong>
                    <div v-if="data.terms_conditions && data.terms_conditions.length > 0" class="text-black" style="color: #000000 !important;">
                        <div v-for="(tc, tcIdx) in data.terms_conditions" :key="tcIdx" class="mb-1" style="line-height: 1.45;">
                            {{ tcIdx + 1 }}. {{ tc }}
                        </div>
                    </div>
                    <div v-else class="text-black" style="color: #000000 !important;">
                        <div class="mb-1" style="line-height: 1.45;">1. {{ $t('Goods once sold are subject to standard return policy.') }}</div>
                        <div class="mb-1" style="line-height: 1.45;">2. {{ $t('Commercial claims require presenting this original invoice.') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ✍️ 3 Signatures in Compact Box (Bottom Pinned) -->
        <div class="row signature-section" style="font-size: 9.5px; margin-top: auto !important; padding-top: 30px;">
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1 mx-2 fw-bold text-black" style="color: #000000 !important;">{{ $t('Received By') }}</div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1 mx-2 fw-bold text-black" style="color: #000000 !important;">{{ $t('Prepared By') }}</div>
            </div>
            <div class="col-4 text-center">
                <div class="border-top border-dark pt-1 mx-2 fw-bold text-black" style="color: #000000 !important;">{{ $t('Authorized Signatory') }}</div>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'InvoiceLayout3',
    props: {
        data: {
            type: Object,
            required: true,
            default: () => ({}),
        },
        showHeaderInfo: {
            type: Boolean,
            default: true,
        },
        siteSetting: {
            type: Object,
            default: () => null,
        },
    },
    computed: {
        currentSite() {
            return this.siteSetting || this.data?.site_setting || this.$root?.site || this.data?.site || {};
        },
        orgMemberships() {
            const s = this.currentSite;
            let list = s?.memberships || s?.organization_memberships;
            if (!list) return [];
            if (typeof list === 'string') {
                try {
                    list = JSON.parse(list);
                    if (typeof list === 'string') {
                        list = JSON.parse(list);
                    }
                } catch (e) {
                    list = [];
                }
            }
            if (!Array.isArray(list)) return [];
            return list.filter(m => m && (m.show_in_invoice === 1 || m.show_in_invoice === true || m.show_in_invoice === '1' || m.show_in_invoice === 'true'));
        },
        storeLogo() {
            const s = this.currentSite;
            if (!s) return '';
            const l1 = s.logo_one;
            if (l1 && typeof l1 === 'string' && l1 !== 'no_server_image' && !l1.includes('no_server_image')) {
                return l1;
            }
            const orig = s.original_logo;
            if (orig && typeof orig === 'string' && orig !== 'no_server_image' && !orig.includes('no_server_image')) {
                return orig;
            }
            if (s.logo && typeof s.logo === 'string' && s.logo.startsWith('http')) {
                return s.logo;
            }
            return '';
        },
    },
    methods: {
        getItemList(inv) {
            return inv?.details || inv?.invoice_details || [];
        },
        getItemTitle(item) {
            return item.title || item.item?.title || item.description || item.reference || 'Item';
        },
        getItemBarcode(item) {
            return item.barcode || item.item?.barcode || '';
        },
        getItemWarranty(item) {
            if (!item) return '';
            const wType = item.warranty_type;
            const wPeriod = item.warranty_period;
            if (wType && wType !== 'none' && wPeriod && typeof wPeriod === 'string' && wPeriod.trim() !== '') {
                const label = wType === 'guarantee' ? 'Guarantee' : 'Warranty';
                return `${label}: ${wPeriod.trim()}`;
            }
            return '';
        },
        getItemSpecs(item) {
            if (!item) return [];
            const specs = [];

            const brand = item.brand_title || item.brand?.title || item.item?.brand?.title;
            if (brand && typeof brand === 'string' && brand.trim() !== '') {
                specs.push({ label: 'Brand', value: brand.trim() });
            }

            const model = item.model_no || item.model || item.item?.model_no || item.series_title || item.series?.title || item.item?.series?.title;
            if (model && typeof model === 'string' && model.trim() !== '') {
                specs.push({ label: 'Model', value: model.trim() });
            }

            const color = item.color_title || item.color?.title || item.color?.name || item.item?.color?.title || item.item?.color?.name;
            if (color && typeof color === 'string' && color.trim() !== '') {
                specs.push({ label: 'Color', value: color.trim() });
            }

            const size = item.size_title || item.size?.title || item.size?.name || item.item?.size?.title || item.item?.size?.name;
            if (size && typeof size === 'string' && size.trim() !== '') {
                specs.push({ label: 'Size', value: size.trim() });
            }

            const warranty = this.getItemWarranty(item);
            if (warranty && typeof warranty === 'string' && warranty.trim() !== '') {
                const isGuarantee = warranty.toLowerCase().startsWith('guarantee');
                const label = isGuarantee ? 'Guarantee' : 'Warranty';
                const val = warranty.replace(/^(Warranty|Guarantee):\s*/i, '').trim();
                if (val !== '') {
                    specs.push({ label, value: val });
                }
            }

            return specs;
        },
        getItemSerials(item) {
            if (!item) return [];
            let list = [];
            const extractSerialStr = (s) => {
                if (!s) return '';
                if (typeof s === 'string') return s.trim();
                if (typeof s === 'object') return (s.serial_no || s.serial_number || s.serial || s.number || '').toString().trim();
                return String(s).trim();
            };
            if (Array.isArray(item.serials) && item.serials.length > 0) {
                list = item.serials.map(extractSerialStr).filter(Boolean);
            } else if (Array.isArray(item.serial_numbers) && item.serial_numbers.length > 0) {
                list = item.serial_numbers.map(extractSerialStr).filter(Boolean);
            } else {
                const raw = item.serial_no || item.serial || item.item_serial || '';
                if (typeof raw === 'string' && raw.trim() !== '') {
                    list = raw.split(/[\r\n,;]+/).map(s => s.trim()).filter(Boolean);
                } else if (Array.isArray(raw)) {
                    list = raw.map(extractSerialStr).filter(Boolean);
                }
            }
            return list;
        },
        getSellerName(inv) {
            if (!inv) return 'Cashier';
            return inv.creator?.name || inv.creator?.full_name || this.$root.user?.name || 'Cashier';
        },
        getSellerId(inv) {
            if (!inv) return '';
            return inv.creator?.employee_id || inv.creator?.id || inv.created_by || this.$root.user?.employee_id || this.$root.user?.id || '';
        },
        getSellerMobile(inv) {
            if (!inv) return '';
            return inv.creator?.mobile || inv.creator?.phone || this.$root.user?.mobile || '';
        },
        formatInvoiceDateTime(inv) {
            if (!inv) return '';
            const dateStr = inv.invoice_date || '';
            if (inv.created_at) {
                try {
                    const d = new Date(inv.created_at);
                    if (!isNaN(d.getTime())) {
                        let hours = d.getHours();
                        const minutes = String(d.getMinutes()).padStart(2, '0');
                        const ampm = hours >= 12 ? 'PM' : 'AM';
                        hours = hours % 12;
                        hours = hours ? String(hours).padStart(2, '0') : '12';
                        const timeStr = `${hours}:${minutes} ${ampm}`;
                        
                        if (dateStr) {
                            return `${dateStr} ${timeStr}`;
                        }
                        const day = String(d.getDate()).padStart(2, '0');
                        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                        const month = months[d.getMonth()];
                        const year = d.getFullYear();
                        return `${day} ${month}, ${year} ${timeStr}`;
                    }
                } catch (e) {
                    return dateStr;
                }
            }
            return dateStr;
        },
        formatQty(val) {
            if (val === null || val === undefined || val === '') return '0';
            const num = Number(val);
            if (isNaN(num)) return val;
            if (Number.isInteger(num)) {
                return num.toString();
            }
            return parseFloat(num.toFixed(3)).toString();
        },
        bengaliNumberToWords(number) {
            const bangla0to99 = [
                "", "এক", "দুই", "তিন", "চার", "পাঁচ", "ছয়", "সাত", "আট", "নয়", "দশ",
                "এগারো", "বারো", "তেরো", "চৌদ্দ", "পনেরো", "ষোল", "সতেরো", "আঠারো", "উনিশ", "বিশ",
                "একুশ", "বাইশ", "তেইশ", "চব্বিশ", "পঁচিশ", "ছাব্বিশ", "সাতাশ", "আটাশ", "উনত্রিশ", "ত্রিশ",
                "একত্রিশ", "বত্রিশ", "তেত্রিশ", "চৌত্রিশ", "পঁয়ত্রিশ", "ছত্রিশ", "সাঁইত্রিশ", "আটত্রিশ", "ঊনচল্লিশ", "চল্লিশ",
                "একচল্লিশ", "বিয়াল্লিশ", "তেতাল্লিশ", "চুয়াল্লিশ", "পঁয়তাল্লিশ", "ছেচল্লিশ", "সাতচল্লিশ", "আটচল্লিশ", "ঊনপঞ্চাশ", "পঞ্চাশ",
                "একান্ন", "বায়ান্ন", "তিপ্পান্ন", "চুয়ান্ন", "পঞ্চান্ন", "ছাপ্পান্ন", "সাতান্ন", "আটান্ন", "ঊনষাট", "ষাট",
                "একষট্টি", "বাষট্টি", "তেষট্টি", "চৌষট্টি", "পঁয়ষট্টি", "ছেষট্টি", "সাতষট্টি", "আটষট্টি", "ঊনসত্তর", "সত্তর",
                "একাত্তর", "বাহাত্তর", "তিয়াত্তর", "চুয়াত্তর", "পঁচাত্তর", "ছিয়াত্তর", "সাতাত্তর", "আটাত্তর", "ঊনআশি", "আশি",
                "একাশি", "বিরাশি", "তিরাশি", "চুরাশি", "পঁচাশি", "ছিয়াশি", "সাতাশি", "আটাশি", "ঊননব্বই", "নব্বই",
                "একানব্বই", "বানব্বই", "তিরানব্বই", "চুরানব্বই", "পঁচানব্বই", "ছিয়ানব্বই", "সাতানব্বই", "আটানব্বই", "নিরানব্বই"
            ];
            const hundreds = ["", "একশত", "দুইশত", "তিনশত", "চারশত", "পাঁচশত", "ছয়শত", "সাতশত", "আটশত", "নয়শত"];

            function convertNumber(n) {
                n = parseInt(n, 10);
                if (n <= 0) return "";
                if (n < 100) return bangla0to99[n] || "";
                let words = [];
                if (n >= 10000000) {
                    const crore = Math.floor(n / 10000000);
                    words.push(convertNumber(crore) + " কোটি");
                    n = n % 10000000;
                }
                if (n >= 100000) {
                    const lakh = Math.floor(n / 100000);
                    words.push(bangla0to99[lakh] + " লক্ষ");
                    n = n % 100000;
                }
                if (n >= 1000) {
                    const thousand = Math.floor(n / 1000);
                    words.push(bangla0to99[thousand] + " হাজার");
                    n = n % 1000;
                }
                if (n >= 100) {
                    const hundred = Math.floor(n / 100);
                    words.push(hundreds[hundred] || (bangla0to99[hundred] + " শত"));
                    n = n % 100;
                }
                if (n > 0) {
                    words.push(bangla0to99[n]);
                }
                return words.join(" ");
            }

            const numFixed = Number(number).toFixed(2);
            const [takaStr, paisaStr] = numFixed.split(".");
            const taka = parseInt(takaStr, 10) || 0;
            const paisa = parseInt(paisaStr, 10) || 0;

            let result = "";
            if (taka > 0) {
                result += convertNumber(taka) + " টাকা";
            }
            if (paisa > 0) {
                result += (result ? " " : "") + bangla0to99[paisa] + " পয়সা";
            }
            return (result.trim() ? result.trim() + " মাত্র" : "শূন্য টাকা মাত্র");
        },
        numberToWords(val) {
            const n = parseFloat(val);
            if (isNaN(n) || n === 0) {
                return this.$locale === 'bn' ? 'শূন্য টাকা মাত্র' : 'Zero Taka Only';
            }
            if (this.$locale === 'bn') {
                return this.bengaliNumberToWords(n);
            }
            
            const a = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
            const b = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            
            function convertGroup(num) {
                let str = '';
                if (num >= 100) {
                    str += a[Math.floor(num / 100)] + ' Hundred ';
                    num %= 100;
                }
                if (num >= 20) {
                    str += b[Math.floor(num / 10)] + (num % 10 !== 0 ? ' ' + a[num % 10] : '') + ' ';
                } else if (num > 0) {
                    str += a[num] + ' ';
                }
                return str.trim();
            }

            let crore = Math.floor(n / 10000000);
            let rem = n % 10000000;
            let lakh = Math.floor(rem / 100000);
            rem %= 100000;
            let thousand = Math.floor(rem / 1000);
            rem %= 1000;
            let hundreds = Math.floor(rem);
            let paisa = Math.round((n - Math.floor(n)) * 100);

            let res = '';
            if (crore > 0) res += convertGroup(crore) + ' Crore ';
            if (lakh > 0) res += convertGroup(lakh) + ' Lakh ';
            if (thousand > 0) res += convertGroup(thousand) + ' Thousand ';
            if (hundreds > 0) res += convertGroup(hundreds) + ' ';

            res = res.trim() + ' Taka';
            if (paisa > 0) {
                res += ' and ' + convertGroup(paisa) + ' Paisa';
            }
            return res + ' Only';
        },
    },
};
</script>

<style scoped>
.text-nowrap {
    white-space: nowrap !important;
}

.invoice-box table,
.invoice-box table > :not(caption) > * > *,
.invoice-box table th,
.invoice-box table td,
.invoice-box table tr {
    background-color: #ffffff !important;
    background: #ffffff !important;
    color: #000000 !important;
    box-shadow: none !important;
}

.invoice-box table thead th {
    background-color: #ffffff !important;
    background: #ffffff !important;
    color: #000000 !important;
}

.invoice-box table.table-bordered {
    border: 1px solid #000000 !important;
    border-collapse: collapse !important;
}

.invoice-box table.table-bordered th,
.invoice-box table.table-bordered td {
    border: 1px solid #000000 !important;
}

.invoice-box {
    display: flex;
    flex-direction: column;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    color: #000000 !important;
}

.signature-section {
    margin-top: auto !important;
    padding-top: 30px;
}

@media print {
    @page {
        size: auto;
        margin: 4mm 5mm;
    }
    html, body {
        height: 100%;
        margin: 0 !important;
        padding: 0 !important;
        background: #fff !important;
        color: #000000 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }
    .invoice-box {
        min-height: 98vh;
        box-shadow: none !important;
        border: none !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .signature-section {
        margin-top: auto !important;
        padding-top: 25px;
        page-break-inside: avoid;
    }
    table {
        border-collapse: collapse !important;
    }
}
</style>
