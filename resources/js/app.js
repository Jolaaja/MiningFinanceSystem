const themeToggleButtons = document.querySelectorAll('[data-theme-toggle]');

const updateThemeControls = (theme) => {
    const isDark = theme === 'dark';

    document.documentElement.dataset.theme = isDark ? 'dark' : 'light';
    themeToggleButtons.forEach((toggle) => {
        if (!(toggle instanceof HTMLButtonElement)) {
            return;
        }

        const label = isDark ? 'Aktifkan mode terang' : 'Aktifkan mode malam';

        toggle.setAttribute('aria-label', label);
        toggle.setAttribute('title', label);
    });
};

updateThemeControls(document.documentElement.dataset.theme);

document.querySelectorAll('[data-invoice-print]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    button.addEventListener('click', () => {
        window.print();
    });
});

const paymentInvoiceSelect = document.querySelector('[name="customer_invoice_id"]');
const paymentAmountInput = document.querySelector('[data-payment-amount]');

if (paymentInvoiceSelect instanceof HTMLSelectElement && paymentAmountInput instanceof HTMLInputElement) {
    const syncPaymentAmountLimit = () => {
        const selectedOption = paymentInvoiceSelect.selectedOptions[0];
        const remaining = selectedOption?.dataset.remaining;

        if (remaining) {
            paymentAmountInput.max = remaining;
            paymentAmountInput.setAttribute('max', remaining);
        } else {
            paymentAmountInput.removeAttribute('max');
        }
    };

    paymentInvoiceSelect.addEventListener('change', syncPaymentAmountLimit);
    syncPaymentAmountLimit();
}

const fundRequestForm = document.querySelector('[data-fund-request-form]');
const fundRequestPreview = document.querySelector('[data-fund-request-preview]');

if (fundRequestForm instanceof HTMLFormElement && fundRequestPreview instanceof HTMLElement) {
    const categoryInput = fundRequestForm.querySelector('[name="expense_category_id"]');
    const equipmentInput = fundRequestForm.querySelector('[name="equipment_id"]');
    const amountInput = fundRequestForm.querySelector('[name="requested_amount"]');
    const dateInput = fundRequestForm.querySelector('[name="needed_by"]');
    const driverInput = fundRequestForm.querySelector('[name="driver_name"]');
    const vehicleTypeInput = fundRequestForm.querySelector('[name="vehicle_type"]');
    const vehiclePlateInput = fundRequestForm.querySelector('[name="vehicle_plate"]');
    const previewCategory = fundRequestPreview.querySelector('[data-fund-category]');
    const previewAmount = fundRequestPreview.querySelector('[data-fund-amount]');
    const previewDate = fundRequestPreview.querySelector('[data-fund-date]');
    const previewVehicle = fundRequestPreview.querySelector('[data-fund-vehicle]');

    if (
        previewCategory instanceof HTMLElement
        && previewAmount instanceof HTMLElement
        && previewDate instanceof HTMLElement
        && previewVehicle instanceof HTMLElement
    ) {
        const currencyFormatter = new Intl.NumberFormat('id-ID');

        const formatNeededDate = (value) => {
            if (!value) {
                return 'Belum diisi';
            }

            const date = new Date(`${value}T00:00:00`);
            if (Number.isNaN(date.getTime())) {
                return 'Belum diisi';
            }

            return new Intl.DateTimeFormat('id-ID', {
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(date);
        };

        const renderFundRequestPreview = () => {
            if (categoryInput instanceof HTMLSelectElement) {
                previewCategory.textContent = categoryInput.selectedOptions[0]?.textContent?.trim() || 'Belum dipilih';
            }

            if (amountInput instanceof HTMLInputElement) {
                const amount = Number(amountInput.value);
                previewAmount.textContent = amount > 0
                    ? `Rp ${currencyFormatter.format(amount)}`
                    : 'Rp 0';
            }

            if (dateInput instanceof HTMLInputElement) {
                previewDate.textContent = formatNeededDate(dateInput.value);
            }

            const unitLabel = equipmentInput instanceof HTMLSelectElement
                ? equipmentInput.selectedOptions[0]?.textContent?.trim()
                : '';
            const driverName = driverInput instanceof HTMLInputElement ? driverInput.value.trim() : '';
            const vehicleType = vehicleTypeInput instanceof HTMLSelectElement
                ? vehicleTypeInput.selectedOptions[0]?.textContent?.trim()
                : '';
            const vehiclePlate = vehiclePlateInput instanceof HTMLInputElement
                ? vehiclePlateInput.value.trim()
                : '';

            if (vehicleType && vehicleType !== 'Tidak terkait kendaraan') {
                const vehicleDetails = [
                    vehicleType,
                    vehiclePlate,
                    driverName,
                ].filter((detail) => detail !== '');
                previewVehicle.textContent = vehicleDetails.join(' · ');
            } else if (unitLabel && unitLabel !== 'Umum / tidak terkait unit') {
                previewVehicle.textContent = unitLabel;
            } else {
                previewVehicle.textContent = 'Umum / tidak terkait unit';
            }
        };

        fundRequestForm.querySelectorAll('input, select, textarea').forEach((input) => {
            input.addEventListener('input', renderFundRequestPreview);
            input.addEventListener('change', renderFundRequestPreview);
        });
        renderFundRequestPreview();
    }
}

const manualInvoiceForm = document.querySelector('[data-manual-invoice-form]');

if (manualInvoiceForm instanceof HTMLFormElement) {
    const itemList = manualInvoiceForm.querySelector('[data-manual-invoice-items]');
    const rowTemplate = manualInvoiceForm.querySelector('[data-manual-invoice-row-template]');
    const preview = manualInvoiceForm.querySelector('[data-manual-invoice-preview]');

    if (
        itemList instanceof HTMLElement
        && rowTemplate instanceof HTMLTemplateElement
        && preview instanceof HTMLElement
    ) {
        const currencyFormatter = new Intl.NumberFormat('id-ID');
        const quantityFormatter = new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2,
        });
        const previewCustomer = preview.querySelector('[data-manual-preview-customer]');
        const previewAddress = preview.querySelector('[data-manual-preview-address]');
        const previewAddressRow = preview.querySelector('[data-manual-preview-address-row]');
        const previewEmailRow = preview.querySelector('[data-manual-preview-email-row]');
        const previewEmail = preview.querySelector('[data-manual-preview-email]');
        const previewPhoneRow = preview.querySelector('[data-manual-preview-phone-row]');
        const previewPhone = preview.querySelector('[data-manual-preview-phone]');
        const previewReferenceRow = preview.querySelector('[data-manual-preview-reference-row]');
        const previewReference = preview.querySelector('[data-manual-preview-reference]');
        const previewTermsRow = preview.querySelector('[data-manual-preview-terms-row]');
        const previewTerms = preview.querySelector('[data-manual-preview-terms]');
        const previewNotesRow = preview.querySelector('[data-manual-preview-notes-row]');
        const previewNotes = preview.querySelector('[data-manual-preview-notes]');
        const previewPaperSizeLabel = preview.querySelector('[data-manual-preview-paper-size-label]');
        const previewRecipientLabel = preview.querySelector('[data-manual-preview-recipient-label]');
        const previewInvoiceDate = preview.querySelector('[data-manual-preview-invoice-date]');
        const previewDueDate = preview.querySelector('[data-manual-preview-due-date]');
        const previewLines = preview.querySelector('[data-manual-preview-lines]');
        const previewTotal = preview.querySelector('[data-manual-preview-total]');
        const customerInput = manualInvoiceForm.querySelector('[name="customer_name"]');
        const addressInput = manualInvoiceForm.querySelector('[name="customer_address"]');
        const emailInput = manualInvoiceForm.querySelector('[name="customer_email"]');
        const phoneInput = manualInvoiceForm.querySelector('[name="customer_phone"]');
        const referenceInput = manualInvoiceForm.querySelector('[name="customer_reference"]');
        const termsInput = manualInvoiceForm.querySelector('[name="payment_terms"]');
        const notesInput = manualInvoiceForm.querySelector('[name="notes"]');
        const invoiceDateInput = manualInvoiceForm.querySelector('[name="invoice_date"]');
        const dueDateInput = manualInvoiceForm.querySelector('[name="due_date"]');
        const paperSizeInput = manualInvoiceForm.querySelector('[name="paper_size"]');
        const recipientLabelInput = manualInvoiceForm.querySelector('[name="recipient_label"]');
        const previewPaper = preview.querySelector('[data-manual-invoice-paper]');

        if (
            previewCustomer instanceof HTMLElement
            && previewAddress instanceof HTMLElement
            && previewAddressRow instanceof HTMLElement
            && previewEmailRow instanceof HTMLElement
            && previewEmail instanceof HTMLElement
            && previewPhoneRow instanceof HTMLElement
            && previewPhone instanceof HTMLElement
            && previewReferenceRow instanceof HTMLElement
            && previewReference instanceof HTMLElement
            && previewTermsRow instanceof HTMLElement
            && previewTerms instanceof HTMLElement
            && previewNotesRow instanceof HTMLElement
            && previewNotes instanceof HTMLElement
            && previewPaperSizeLabel instanceof HTMLElement
            && previewRecipientLabel instanceof HTMLElement
            && previewInvoiceDate instanceof HTMLElement
            && previewDueDate instanceof HTMLElement
            && previewLines instanceof HTMLTableSectionElement
            && previewTotal instanceof HTMLElement
            && paperSizeInput instanceof HTMLSelectElement
            && recipientLabelInput instanceof HTMLSelectElement
            && previewPaper instanceof HTMLElement
        ) {
            const printPageStyle = document.createElement('style');
            const printPageSizes = {
                a4: 'A4',
                a5: 'A5',
                letter: 'Letter',
            };
            printPageStyle.dataset.manualInvoicePageStyle = '';
            document.head.append(printPageStyle);

            const formatDate = (value) => {
                if (!value) {
                    return '';
                }

                const date = new Date(`${value}T00:00:00`);
                if (Number.isNaN(date.getTime())) {
                    return '';
                }

                return new Intl.DateTimeFormat('id-ID', {
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                }).format(date);
            };

            const createCell = (value, className = '') => {
                const cell = document.createElement('td');
                cell.textContent = value;
                if (className) {
                    cell.className = className;
                }

                return cell;
            };

            const updateManualInvoiceRows = () => {
                const rows = Array.from(itemList.querySelectorAll('[data-manual-invoice-row]'));

                rows.forEach((row, index) => {
                    const number = row.querySelector('[data-manual-invoice-row-number]');
                    const removeButton = row.querySelector('[data-remove-manual-invoice-row]');

                    if (number instanceof HTMLElement) {
                        number.textContent = String(index + 1);
                    }
                    if (removeButton instanceof HTMLButtonElement) {
                        removeButton.disabled = rows.length === 1;
                    }
                });
            };

            const renderManualInvoicePreview = () => {
                previewPaper.dataset.paperSize = paperSizeInput.value;
                const printPageSize = printPageSizes[paperSizeInput.value] || printPageSizes.a4;
                previewPaperSizeLabel.textContent = printPageSize;
                printPageStyle.textContent = `@page { size: ${printPageSize} portrait; margin: 0; }`;
                previewRecipientLabel.textContent = recipientLabelInput.selectedOptions[0]?.textContent?.trim() || 'Tagihan untuk';

                if (customerInput instanceof HTMLInputElement) {
                    previewCustomer.textContent = customerInput.value.trim() || 'Nama pelanggan';
                }
                if (addressInput instanceof HTMLTextAreaElement) {
                    const address = addressInput.value.trim();
                    previewAddress.textContent = address;
                    previewAddressRow.hidden = !address;
                }
                if (emailInput instanceof HTMLInputElement) {
                    const email = emailInput.value.trim();
                    previewEmail.textContent = email ? `Email: ${email}` : '';
                    previewEmailRow.hidden = !email;
                }
                if (phoneInput instanceof HTMLInputElement) {
                    const phone = phoneInput.value.trim();
                    previewPhone.textContent = phone ? `Telepon: ${phone}` : '';
                    previewPhoneRow.hidden = !phone;
                }
                if (referenceInput instanceof HTMLInputElement) {
                    const reference = referenceInput.value.trim();
                    previewReference.textContent = reference;
                    previewReferenceRow.hidden = !reference;
                }
                if (termsInput instanceof HTMLTextAreaElement) {
                    const terms = termsInput.value.trim();
                    previewTerms.textContent = terms;
                    previewTermsRow.hidden = !terms;
                }
                if (notesInput instanceof HTMLTextAreaElement) {
                    const notes = notesInput.value.trim();
                    previewNotes.textContent = notes;
                    previewNotesRow.hidden = !notes;
                }
                if (
                    invoiceDateInput instanceof HTMLInputElement
                    && dueDateInput instanceof HTMLInputElement
                ) {
                    const invoiceDate = formatDate(invoiceDateInput.value);
                    const dueDate = formatDate(dueDateInput.value);
                    previewInvoiceDate.textContent = invoiceDate || '—';
                    previewDueDate.textContent = dueDate || '—';
                    dueDateInput.min = invoiceDateInput.value;
                }

                const rows = Array.from(itemList.querySelectorAll('[data-manual-invoice-row]'));
                let totalAmount = 0n;
                previewLines.replaceChildren();

                rows.forEach((row) => {
                    const descriptionInput = row.querySelector('[data-manual-item-description]');
                    const quantityInput = row.querySelector('[data-manual-item-quantity]');
                    const unitInput = row.querySelector('[data-manual-item-unit]');
                    const priceInput = row.querySelector('[data-manual-item-price]');

                    if (
                        !(descriptionInput instanceof HTMLInputElement)
                        || !(quantityInput instanceof HTMLInputElement)
                        || !(unitInput instanceof HTMLInputElement)
                        || !(priceInput instanceof HTMLInputElement)
                    ) {
                        return;
                    }

                    const quantityMatch = quantityInput.value.match(/^(\d+)(?:\.(\d{0,2}))?$/);
                    const priceMatch = priceInput.value.match(/^\d+$/);
                    let lineAmount = null;
                    if (quantityMatch && priceMatch) {
                        const quantityHundredths = BigInt(quantityMatch[1]) * 100n
                            + BigInt((quantityMatch[2] || '').padEnd(2, '0') || '0');
                        const unitPrice = BigInt(priceMatch[0]);
                        lineAmount = (quantityHundredths * unitPrice + 50n) / 100n;
                        totalAmount += lineAmount;
                    }

                    const rowElement = document.createElement('tr');
                    const unit = unitInput.value.trim() || 'unit';
                    rowElement.append(
                        createCell(descriptionInput.value.trim() || '—'),
                        createCell(quantityMatch
                            ? `${quantityFormatter.format(Number(quantityInput.value))} ${unit}`
                            : '—'),
                        createCell(priceMatch ? `Rp ${currencyFormatter.format(BigInt(priceMatch[0]))}` : '—'),
                        createCell(lineAmount === null ? '—' : `Rp ${currencyFormatter.format(lineAmount)}`, 'amount'),
                    );
                    previewLines.append(rowElement);
                });

                if (rows.length === 0) {
                    const emptyRow = document.createElement('tr');
                    const emptyCell = createCell('Tambahkan rincian untuk melihat pratinjau.');
                    emptyCell.colSpan = 4;
                    emptyCell.className = 'invoice-preview-empty';
                    emptyRow.append(emptyCell);
                    previewLines.append(emptyRow);
                }

                previewTotal.textContent = `Rp ${currencyFormatter.format(totalAmount)}`;
                updateManualInvoiceRows();
            };

            manualInvoiceForm.addEventListener('input', renderManualInvoicePreview);
            manualInvoiceForm.addEventListener('change', renderManualInvoicePreview);
            manualInvoiceForm.addEventListener('click', (event) => {
                if (!(event.target instanceof Element)) {
                    return;
                }

                if (event.target.closest('[data-add-manual-invoice-row]')) {
                    const rowIndex = Number(itemList.dataset.nextIndex || '0');
                    const row = rowTemplate.content.cloneNode(true);

                    row.querySelectorAll('[id], [name], label[for]').forEach((element) => {
                        if (element instanceof HTMLElement) {
                            ['id', 'name', 'for'].forEach((attribute) => {
                                const value = element.getAttribute(attribute);
                                if (value) {
                                    element.setAttribute(attribute, value.replaceAll('__INDEX__', String(rowIndex)));
                                }
                            });
                        }
                    });
                    itemList.append(row);
                    itemList.dataset.nextIndex = String(rowIndex + 1);
                    renderManualInvoicePreview();
                }

                const removeButton = event.target.closest('[data-remove-manual-invoice-row]');
                if (removeButton instanceof HTMLButtonElement) {
                    const row = removeButton.closest('[data-manual-invoice-row]');
                    if (row && itemList.querySelectorAll('[data-manual-invoice-row]').length > 1) {
                        row.remove();
                        renderManualInvoicePreview();
                    }
                }
            });
            renderManualInvoicePreview();
        }
    }
}

const invoicePreviewForm = document.querySelector('[data-invoice-preview-form]');
const invoicePreview = document.querySelector('[data-invoice-preview]');

if (invoicePreviewForm instanceof HTMLFormElement && invoicePreview instanceof HTMLElement) {
    const previewLines = invoicePreview.querySelector('[data-invoice-preview-lines]');
    const previewDate = invoicePreview.querySelector('[data-invoice-preview-date]');
    const previewCount = invoicePreview.querySelector('[data-invoice-preview-count]');
    const previewTotal = invoicePreview.querySelector('[data-invoice-preview-total]');
    const previewRecipientLabel = invoicePreview.querySelector('[data-invoice-preview-recipient-label]');
    const invoiceDateInput = invoicePreviewForm.querySelector('input[name="invoice_date"]');
    const paperSizeInput = invoicePreviewForm.querySelector('select[name="paper_size"]');
    const recipientLabelInput = invoicePreviewForm.querySelector('select[name="recipient_label"]');

    if (
        previewLines instanceof HTMLTableSectionElement
        && previewDate instanceof HTMLElement
        && previewCount instanceof HTMLElement
        && previewTotal instanceof HTMLElement
        && previewRecipientLabel instanceof HTMLElement
        && recipientLabelInput instanceof HTMLSelectElement
    ) {
        const currencyFormatter = new Intl.NumberFormat('id-ID');
        const quantityFormatter = new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });

        const createCell = (value) => {
            const cell = document.createElement('td');
            cell.textContent = value;

            return cell;
        };

        const renderInvoicePreview = () => {
            previewRecipientLabel.textContent = recipientLabelInput.selectedOptions[0]?.textContent?.trim() || 'Tagihan untuk';

            if (paperSizeInput instanceof HTMLSelectElement) {
                invoicePreview.dataset.paperSize = paperSizeInput.value;
            }

            const selectedDeliveries = Array.from(
                invoicePreviewForm.querySelectorAll('input[data-invoice-delivery]:checked'),
            ).filter((input) => input instanceof HTMLInputElement);
            let totalAmount = 0n;

            previewLines.replaceChildren();

            if (selectedDeliveries.length === 0) {
                const emptyRow = document.createElement('tr');
                const emptyCell = createCell('Pilih perjalanan untuk melihat rincian invoice.');
                emptyCell.colSpan = 5;
                emptyCell.className = 'invoice-preview-empty';
                emptyRow.append(emptyCell);
                previewLines.append(emptyRow);
            }

            selectedDeliveries.forEach((input) => {
                const row = document.createElement('tr');
                const vehicleCell = document.createElement('td');
                const vehicle = document.createElement('strong');
                const driverName = input.dataset.deliveryDriver;
                const ticketReference = input.dataset.deliveryTicket;
                const quantity = Number(input.dataset.deliveryQuantity);
                const quantityUnit = input.dataset.deliveryUnit || '';
                const unitPrice = BigInt(input.dataset.deliveryPrice || '0');
                const amount = BigInt(input.dataset.deliveryAmount || '0');

                vehicle.textContent = input.dataset.deliveryVehicle || '';
                vehicleCell.append(vehicle);

                if (driverName) {
                    const driver = document.createElement('small');
                    driver.textContent = driverName;
                    vehicleCell.append(driver);
                }

                if (ticketReference) {
                    const ticket = document.createElement('small');
                    ticket.textContent = `Tiket ${ticketReference}`;
                    vehicleCell.append(ticket);
                }

                row.append(
                    createCell(input.dataset.deliveryDate || ''),
                    vehicleCell,
                    createCell(`${quantityFormatter.format(quantity)} ${quantityUnit}`),
                    createCell(`Rp ${currencyFormatter.format(unitPrice)} / ${quantityUnit}`),
                    createCell(`Rp ${currencyFormatter.format(amount)}`),
                );
                previewLines.append(row);
                totalAmount += amount;
            });

            previewCount.textContent = `${selectedDeliveries.length} perjalanan dipilih`;
            previewTotal.textContent = `Rp ${currencyFormatter.format(totalAmount)}`;

            if (invoiceDateInput instanceof HTMLInputElement) {
                if (invoiceDateInput.value) {
                    const [year, month, day] = invoiceDateInput.value.split('-').map(Number);
                    const invoiceDate = new Date(year, month - 1, day);

                    previewDate.textContent = invoiceDate.toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'long',
                        year: 'numeric',
                    });
                } else {
                    previewDate.textContent = '—';
                }
            }
        };

        invoicePreviewForm.addEventListener('change', renderInvoicePreview);
        renderInvoicePreview();
    }
}

themeToggleButtons.forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';

        updateThemeControls(nextTheme);

        try {
            localStorage.setItem('nkm-finance-theme', nextTheme);
        } catch (error) {
            console.error('Preferensi tema tidak dapat disimpan ke penyimpanan browser.', error);
        }
    });
});

const appSplash = document.querySelector('[data-app-splash]');

if (appSplash instanceof HTMLDivElement) {
    const splashStorageKey = 'nkm-finance-splash-shown';
    let shouldShowSplash = true;

    try {
        shouldShowSplash = sessionStorage.getItem(splashStorageKey) !== 'true';

        if (shouldShowSplash) {
            sessionStorage.setItem(splashStorageKey, 'true');
        }
    } catch (error) {
        console.warn('Penyimpanan sesi browser tidak tersedia; splash dapat muncul kembali di halaman lain.', error);
    }

    if (shouldShowSplash) {
        appSplash.hidden = false;
        const pageContent = Array.from(document.body.children).filter((element) => element !== appSplash);

        pageContent.forEach((element) => {
            if (element instanceof HTMLElement) {
                element.inert = true;
            }
        });

        appSplash.addEventListener('animationend', (event) => {
            if (event.animationName === 'app-splash-exit') {
                appSplash.hidden = true;
                pageContent.forEach((element) => {
                    if (element instanceof HTMLElement) {
                        element.inert = false;
                    }
                });
            }
        });
    }
}

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    if (!(toggle instanceof HTMLButtonElement)) {
        return;
    }

    const inputId = toggle.getAttribute('aria-controls');
    const passwordInput = inputId ? document.getElementById(inputId) : null;

    if (!(passwordInput instanceof HTMLInputElement)) {
        return;
    }

    toggle.addEventListener('click', () => {
        const isVisible = passwordInput.type === 'text';

        passwordInput.type = isVisible ? 'password' : 'text';
        toggle.setAttribute('aria-pressed', String(!isVisible));
        toggle.setAttribute('aria-label', isVisible ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
    });
});

document.querySelectorAll('[data-worklog-duration]').forEach((form) => {
    const startField = form.querySelector('#start_time');
    const endField = form.querySelector('#end_time');
    const preview = form.querySelector('#duration-preview');

    if (!startField || !endField || !preview) {
        return;
    }

    const updateDuration = () => {
        if (!startField.value || !endField.value) {
            preview.textContent = 'Isi jam mulai dan selesai untuk melihat perkiraan durasi.';
            return;
        }

        const [startHour, startMinute] = startField.value.split(':').map(Number);
        const [endHour, endMinute] = endField.value.split(':').map(Number);
        const start = startHour * 60 + startMinute;
        let end = endHour * 60 + endMinute;

        if (start === end) {
            preview.textContent = 'Jam mulai dan selesai tidak boleh sama.';
            return;
        }

        const endsNextDay = end < start;

        if (endsNextDay) {
            end += 24 * 60;
        }

        const duration = end - start;
        const hours = Math.floor(duration / 60);
        const minutes = duration % 60;
        const durationText = `${hours} jam${minutes > 0 ? ` ${minutes} menit` : ''}`;

        preview.textContent = `Perkiraan durasi: ${durationText}${endsNextDay ? ' · selesai esok hari' : ''}. Tanggal laporan mengikuti tanggal mulai.`;
    };

    startField.addEventListener('input', updateDuration);
    endField.addEventListener('input', updateDuration);
    updateDuration();
});

document.querySelectorAll('[data-hour-meter-select]').forEach((equipmentSelect) => {
    const form = equipmentSelect.closest('form');
    const meterFields = form?.querySelector('[data-meter-fields]');

    if (!meterFields) {
        return;
    }

    const updateMeterFields = () => {
        const selectedOption = equipmentSelect.selectedOptions[0];
        const usesHourMeter = selectedOption?.dataset.usesHourMeter === '1';

        meterFields.hidden = !usesHourMeter;
        meterFields.querySelectorAll('input').forEach((input) => {
            input.disabled = !usesHourMeter;
        });
    };

    equipmentSelect.addEventListener('change', updateMeterFields);
    updateMeterFields();
});

document.querySelectorAll('[data-live-camera-capture]').forEach((field) => {
    const video = field.querySelector('[data-camera-video]');
    const image = field.querySelector('[data-camera-image]');
    const fileInput = field.querySelector('[data-camera-file]');
    const startButton = field.querySelector('[data-camera-start]');
    const captureButton = field.querySelector('[data-camera-capture]');
    const retakeButton = field.querySelector('[data-camera-retake]');
    const feedback = field.querySelector('[data-camera-feedback]');
    const errorMessage = field.querySelector('[data-camera-error]');

    if (
        !(video instanceof HTMLVideoElement)
        || !(image instanceof HTMLImageElement)
        || !(fileInput instanceof HTMLInputElement)
        || !(startButton instanceof HTMLButtonElement)
        || !(captureButton instanceof HTMLButtonElement)
        || !(retakeButton instanceof HTMLButtonElement)
        || !(feedback instanceof HTMLElement)
        || !(errorMessage instanceof HTMLElement)
    ) {
        return;
    }

    let cameraStream = null;
    let previewUrl = null;

    const stopCamera = () => {
        cameraStream?.getTracks().forEach((track) => track.stop());
        cameraStream = null;
        video.srcObject = null;
    };

    const releasePreview = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        image.removeAttribute('src');
    };

    const clearSelectedFile = () => {
        fileInput.value = '';
        releasePreview();
    };

    const showError = (message) => {
        errorMessage.textContent = message;
        errorMessage.hidden = false;
        feedback.textContent = 'Foto belum siap dikirim.';
    };

    const clearError = () => {
        errorMessage.textContent = '';
        errorMessage.hidden = true;
    };

    const openCamera = async () => {
        clearError();
        clearSelectedFile();
        image.hidden = true;

        if (!navigator.onLine) {
            showError('Sambungkan ponsel ke internet sebelum membuka kamera dan mencatat tahap perjalanan.');
            return;
        }

        if (!window.isSecureContext) {
            showError('Kamera hanya dapat digunakan melalui HTTPS. Hubungi pengelola aplikasi untuk mengaktifkan koneksi aman.');
            return;
        }

        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            showError('Peramban ini tidak mendukung kamera langsung. Coba peramban terbaru pada ponsel.');
            return;
        }

        try {
            stopCamera();
            cameraStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } },
                audio: false,
            });
            video.srcObject = cameraStream;
            video.hidden = false;
            image.hidden = true;
            captureButton.hidden = false;
            captureButton.disabled = true;
            startButton.hidden = true;
            retakeButton.hidden = true;
            await video.play();

            if (video.videoWidth > 0) {
                captureButton.disabled = false;
            } else {
                video.addEventListener('loadeddata', () => {
                    captureButton.disabled = video.videoWidth === 0;
                }, { once: true });
            }
        } catch (error) {
            stopCamera();
            video.hidden = true;
            captureButton.hidden = true;
            startButton.hidden = false;

            if (error instanceof DOMException && error.name === 'NotAllowedError') {
                showError('Izin kamera ditolak. Izinkan akses kamera di pengaturan peramban lalu coba lagi.');
            } else if (error instanceof DOMException && error.name === 'NotFoundError') {
                showError('Kamera tidak ditemukan pada perangkat ini.');
            } else if (error instanceof DOMException && error.name === 'NotReadableError') {
                showError('Kamera sedang digunakan aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.');
            } else {
                showError('Kamera tidak dapat dibuka. Periksa izin dan koneksi HTTPS, lalu coba lagi.');
                console.error('Kamera langsung tidak dapat dibuka.', error);
            }
        }
    };

    startButton.addEventListener('click', openCamera);
    retakeButton.addEventListener('click', () => {
        clearSelectedFile();
        openCamera();
    });

    captureButton.addEventListener('click', () => {
        clearError();

        if (!cameraStream || video.videoWidth === 0 || video.videoHeight === 0) {
            showError('Kamera belum siap. Tunggu gambar kamera tampil, lalu ambil foto lagi.');
            return;
        }

        const maxDimension = 1920;
        const scale = Math.min(1, maxDimension / Math.max(video.videoWidth, video.videoHeight));
        const canvas = document.createElement('canvas');

        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);

        if (!navigator.onLine) {
            showError('Koneksi internet terputus. Sambungkan kembali sebelum mengambil dan mengirim foto tahap ini.');
            return;
        }

        const context = canvas.getContext('2d');

        if (!context || typeof canvas.toBlob !== 'function') {
            showError('Peramban tidak dapat menyiapkan foto kamera. Coba peramban terbaru pada ponsel.');
            return;
        }

        context.drawImage(video, 0, 0, canvas.width, canvas.height);
        captureButton.disabled = true;
        canvas.toBlob((blob) => {
            if (!blob) {
                captureButton.disabled = false;
                showError('Foto dari kamera tidak dapat disiapkan. Coba ambil ulang.');
                return;
            }

            try {
                const file = new File([blob], `${fileInput.name}-${Date.now()}.jpg`, {
                    type: 'image/jpeg',
                    lastModified: Date.now(),
                });
                const transfer = new DataTransfer();

                transfer.items.add(file);
                fileInput.files = transfer.files;
                previewUrl = URL.createObjectURL(file);
                image.src = previewUrl;
                image.hidden = false;
                video.hidden = true;
                captureButton.hidden = true;
                retakeButton.hidden = false;
                feedback.textContent = 'Foto kamera siap dikirim saat perangkat tersambung ke internet.';
                stopCamera();
            } catch (error) {
                captureButton.disabled = false;
                showError('Peramban tidak dapat menyiapkan foto untuk dikirim. Coba peramban terbaru.');
                console.error('Foto kamera tidak dapat dipersiapkan untuk pengiriman.', error);
            }
        }, 'image/jpeg', 0.85);
    });

    window.addEventListener('pagehide', stopCamera, { once: true });
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const cameraFields = Array.from(form.querySelectorAll('[data-live-camera-capture]'));
    const incompleteField = cameraFields.find((field) => {
        const fileInput = field.querySelector('input[type="file"]');

        return !(fileInput instanceof HTMLInputElement) || fileInput.files?.length !== 1;
    });

    if (!incompleteField && (navigator.onLine || cameraFields.length === 0)) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const fieldToNotify = incompleteField || cameraFields[0];
    const errorMessage = fieldToNotify?.querySelector('[data-camera-error]');

    if (errorMessage instanceof HTMLElement) {
        errorMessage.textContent = navigator.onLine
            ? 'Ambil foto dari kamera langsung sebelum formulir dikirim.'
            : 'Sambungkan ponsel ke internet sebelum mengirim bukti tahap perjalanan.';
        errorMessage.hidden = false;
    }

    fieldToNotify?.querySelector('[data-camera-start]')?.focus();
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    const submitter = event.submitter;

    if (!(form instanceof HTMLFormElement) || form.method === 'get' || !(submitter instanceof HTMLButtonElement)) {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    form.dataset.submitting = 'true';
    submitter.dataset.originalContent = submitter.innerHTML;
    submitter.setAttribute('aria-busy', 'true');
    submitter.textContent = submitter.dataset.loadingLabel || 'Memproses...';
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        form.removeAttribute('data-submitting');
        form.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
            button.removeAttribute('aria-busy');
            button.innerHTML = button.dataset.originalContent || button.innerHTML;
            delete button.dataset.originalContent;
        });
    });
});

const evidenceStatusRoot = document.querySelector('[data-evidence-status-url]');
const evidencePreviewDialog = document.querySelector('[data-evidence-dialog]');
const evidencePreviewImage = evidencePreviewDialog?.querySelector('[data-evidence-image]');
const evidencePreviewCaption = evidencePreviewDialog?.querySelector('[data-evidence-caption]');
const evidencePreviewError = evidencePreviewDialog?.querySelector('[data-evidence-error]');
const evidenceUpdateFeedback = document.querySelector('[data-evidence-update-feedback]');
let activeEvidenceType = null;
let activePhotoEvidenceId = null;

if (
    evidencePreviewDialog instanceof HTMLDialogElement
    && evidencePreviewImage instanceof HTMLImageElement
    && evidencePreviewCaption instanceof HTMLElement
) {
    evidencePreviewImage.addEventListener('load', () => {
        evidencePreviewImage.hidden = false;

        if (evidencePreviewError instanceof HTMLElement) {
            evidencePreviewError.hidden = true;
        }
    });

    evidencePreviewImage.addEventListener('error', () => {
        evidencePreviewImage.hidden = true;

        if (evidencePreviewError instanceof HTMLElement) {
            evidencePreviewError.hidden = false;
        }
    });

    document.querySelectorAll('[data-evidence-preview]').forEach((previewLink) => {
        if (!(previewLink instanceof HTMLAnchorElement)) {
            return;
        }

        previewLink.addEventListener('click', (event) => {
            if (typeof evidencePreviewDialog.showModal !== 'function') {
                return;
            }

            event.preventDefault();
            activeEvidenceType = previewLink.closest('[data-evidence-item]')?.dataset.evidenceType || null;
            activePhotoEvidenceId = previewLink.closest('[data-photo-evidence]')?.dataset.photoEvidenceId || null;
            evidencePreviewImage.hidden = false;

            if (evidencePreviewError instanceof HTMLElement) {
                evidencePreviewError.hidden = true;
            }

            evidencePreviewImage.src = previewLink.dataset.evidenceUrl || previewLink.href;
            evidencePreviewImage.alt = `Bukti foto ${previewLink.dataset.evidenceLabel || 'perjalanan'}`;
            evidencePreviewCaption.textContent = previewLink.dataset.evidenceLabel || 'Bukti foto perjalanan';
            evidencePreviewDialog.showModal();
        });
    });

    evidencePreviewDialog.querySelector('[data-evidence-close]')?.addEventListener('click', () => {
        evidencePreviewDialog.close();
    });

    evidencePreviewDialog.addEventListener('click', (event) => {
        if (event.target === evidencePreviewDialog) {
            evidencePreviewDialog.close();
        }
    });

    evidencePreviewDialog.addEventListener('close', () => {
        activeEvidenceType = null;
        activePhotoEvidenceId = null;
        evidencePreviewImage.removeAttribute('src');
        evidencePreviewImage.hidden = false;

        if (evidencePreviewError instanceof HTMLElement) {
            evidencePreviewError.hidden = true;
        }
    });
}

const photoEvidenceItems = Array.from(document.querySelectorAll('[data-photo-evidence]'));

if (photoEvidenceItems.length > 0) {
    let photoEvidenceRefreshInProgress = false;

    const refreshPhotoEvidence = async () => {
        if (document.visibilityState === 'hidden' || photoEvidenceRefreshInProgress) {
            return;
        }

        photoEvidenceRefreshInProgress = true;

        try {
            await Promise.all(photoEvidenceItems.map(async (item) => {
                if (!(item instanceof HTMLElement)) {
                    return;
                }

                const statusUrl = item.dataset.photoEvidenceStatusUrl;
                const response = await fetch(statusUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error(`Status bukti foto gagal diperbarui (HTTP ${response.status}).`);
                }

                const evidence = await response.json();
                const previewLink = item.querySelector('[data-evidence-preview]');
                const uploadedAt = item.querySelector('[data-evidence-uploaded-at]');
                const uploadedBy = item.querySelector('[data-evidence-uploaded-by]');
                const feedback = item.querySelector('[data-photo-evidence-feedback]');

                if (
                    !(previewLink instanceof HTMLAnchorElement)
                    || !(uploadedAt instanceof HTMLElement)
                    || !(uploadedBy instanceof HTMLElement)
                    || typeof evidence.url !== 'string'
                    || (typeof evidence.version !== 'number' && typeof evidence.version !== 'string')
                    || typeof evidence.uploaded_by !== 'string'
                    || typeof evidence.uploaded_at_label !== 'string'
                    || typeof evidence.can_edit !== 'boolean'
                ) {
                    throw new Error('Informasi status bukti foto yang diterima tidak valid.');
                }

                const previousVersion = uploadedAt.dataset.evidenceVersion || '';
                const nextVersion = String(evidence.version);
                const nextUploadAt = typeof evidence.uploaded_at === 'string' ? evidence.uploaded_at : '';

                previewLink.href = evidence.url;
                previewLink.dataset.evidenceUrl = evidence.url;
                uploadedAt.textContent = evidence.uploaded_at_label;
                uploadedAt.dataset.evidenceUploadedAt = nextUploadAt;
                uploadedAt.dataset.evidenceVersion = nextVersion;
                uploadedBy.textContent = evidence.uploaded_by;

                if (!evidence.can_edit) {
                    item.querySelector('[data-photo-evidence-edit]')?.setAttribute('hidden', '');
                }

                if (previousVersion !== '' && previousVersion !== nextVersion) {
                    const message = `Foto diperbarui oleh ${evidence.uploaded_by} pada ${evidence.uploaded_at_label}.`;

                    if (feedback instanceof HTMLElement) {
                        feedback.textContent = message;
                        feedback.hidden = false;
                    }

                    if (
                        activePhotoEvidenceId === item.dataset.photoEvidenceId
                        && evidencePreviewDialog instanceof HTMLDialogElement
                        && evidencePreviewImage instanceof HTMLImageElement
                    ) {
                        evidencePreviewImage.src = evidence.url;
                    }
                }
            }));
        } catch (error) {
            console.error('Gagal memperbarui informasi bukti foto:', error);
        } finally {
            photoEvidenceRefreshInProgress = false;
        }
    };

    window.setInterval(refreshPhotoEvidence, 10_000);
    document.addEventListener('visibilitychange', refreshPhotoEvidence);
}

if (evidenceStatusRoot instanceof HTMLElement && evidenceUpdateFeedback instanceof HTMLElement) {
    let evidenceStatusRefreshInProgress = false;

    const refreshEvidenceStatus = async () => {
        if (document.visibilityState === 'hidden' || evidenceStatusRefreshInProgress) {
            return;
        }

        evidenceStatusRefreshInProgress = true;

        try {
            const response = await fetch(evidenceStatusRoot.dataset.evidenceStatusUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`Status foto gagal diperbarui (HTTP ${response.status}).`);
            }

            const payload = await response.json();

            if (!payload.evidence || typeof payload.evidence !== 'object') {
                throw new Error('Informasi status foto yang diterima tidak valid.');
            }

            Object.entries(payload.evidence).forEach(([evidenceType, evidence]) => {
                const item = document.querySelector(`[data-evidence-item][data-evidence-type="${evidenceType}"]`);
                const previewLink = item?.querySelector('[data-evidence-preview]');
                const uploadedAt = item?.querySelector('[data-evidence-uploaded-at]');
                const uploadedBy = item?.querySelector('[data-evidence-uploaded-by]');

                if (
                    !(item instanceof HTMLElement)
                    || !(previewLink instanceof HTMLAnchorElement)
                    || !(uploadedAt instanceof HTMLElement)
                    || !(uploadedBy instanceof HTMLElement)
                    || typeof evidence.url !== 'string'
                    || (typeof evidence.version !== 'number' && typeof evidence.version !== 'string')
                    || typeof evidence.uploaded_by !== 'string'
                    || typeof evidence.uploaded_at_label !== 'string'
                ) {
                    throw new Error(`Informasi foto ${evidenceType} tidak lengkap.`);
                }

                const nextUploadAt = typeof evidence.uploaded_at === 'string' ? evidence.uploaded_at : '';
                const previousVersion = uploadedAt.dataset.evidenceVersion || '';
                const nextVersion = String(evidence.version);

                previewLink.href = evidence.url;
                previewLink.dataset.evidenceUrl = evidence.url;
                uploadedAt.textContent = evidence.uploaded_at_label;
                uploadedAt.dataset.evidenceUploadedAt = nextUploadAt;
                uploadedAt.dataset.evidenceVersion = nextVersion;
                uploadedBy.textContent = evidence.uploaded_by;

                if (previousVersion !== '' && previousVersion !== nextVersion) {
                    const label = previewLink.dataset.evidenceLabel || 'Foto perjalanan';
                    evidenceUpdateFeedback.textContent = `${label} diperbarui oleh ${evidence.uploaded_by} pada ${evidence.uploaded_at_label}.`;
                    evidenceUpdateFeedback.hidden = false;

                    if (
                        activeEvidenceType === evidenceType
                        && evidencePreviewDialog instanceof HTMLDialogElement
                        && evidencePreviewImage instanceof HTMLImageElement
                    ) {
                        evidencePreviewImage.src = evidence.url;
                    }
                }
            });
        } catch (error) {
            console.error('Gagal memperbarui informasi foto perjalanan:', error);
        } finally {
            evidenceStatusRefreshInProgress = false;
        }
    };

    window.setInterval(refreshEvidenceStatus, 10_000);
    document.addEventListener('visibilitychange', refreshEvidenceStatus);
}

const unreadNotificationCount = document.querySelector('[data-unread-notification-count]');
const notificationSoundToggle = document.querySelector('[data-notification-sound-toggle]');

if (unreadNotificationCount) {
    let previousPendingReviewCount = null;
    let notificationAudioContext = null;
    let notificationSoundEnabled = notificationSoundToggle instanceof HTMLButtonElement;
    const notificationSoundPreferenceKey = 'nkm-finance-notification-sound';

    if (notificationSoundToggle instanceof HTMLButtonElement) {
        try {
            notificationSoundEnabled = localStorage.getItem(notificationSoundPreferenceKey) !== 'off';
        } catch (error) {
            console.warn('Preferensi bunyi notifikasi tidak dapat dibaca dari penyimpanan browser.', error);
        }
    }

    const saveNotificationSoundPreference = () => {
        try {
            localStorage.setItem(notificationSoundPreferenceKey, notificationSoundEnabled ? 'on' : 'off');
        } catch (error) {
            console.error('Preferensi bunyi notifikasi tidak dapat disimpan ke penyimpanan browser.', error);
        }
    };

    const updateNotificationSoundToggle = () => {
        if (!(notificationSoundToggle instanceof HTMLButtonElement)) {
            return;
        }

        notificationSoundToggle.setAttribute('aria-pressed', String(notificationSoundEnabled));
        notificationSoundToggle.setAttribute(
            'aria-label',
            notificationSoundEnabled ? 'Matikan suara notifikasi' : 'Nyalakan suara notifikasi',
        );
        notificationSoundToggle.title = notificationSoundEnabled
            ? notificationAudioContext?.state === 'running'
                ? 'Suara notifikasi aktif'
                : 'Notif ON; suara mulai setelah interaksi pertama di halaman'
            : 'Suara notifikasi nonaktif';
        notificationSoundToggle.textContent = notificationSoundEnabled ? 'Notif ON' : 'Notif OFF';
    };

    const getNotificationAudioContext = () => {
        if (notificationAudioContext) {
            return notificationAudioContext;
        }

        if (typeof window.AudioContext !== 'function') {
            console.error('Peramban ini tidak mendukung bunyi notifikasi.');
            return null;
        }

        try {
            notificationAudioContext = new window.AudioContext();
        } catch (error) {
            console.error('Konteks audio notifikasi tidak dapat dibuat.', error);
            return null;
        }

        return notificationAudioContext;
    };

    const unlockNotificationSound = async () => {
        if (!notificationSoundEnabled) {
            return;
        }

        const audioContext = getNotificationAudioContext();

        if (!audioContext) {
            notificationSoundEnabled = false;
            updateNotificationSoundToggle();
            return;
        }

        try {
            await audioContext.resume();
        } catch (error) {
            console.warn('Bunyi notifikasi menunggu interaksi di halaman.', error);
            return;
        }

        if (audioContext.state === 'running') {
            document.removeEventListener('pointerdown', unlockNotificationSound);
            document.removeEventListener('keydown', unlockNotificationSound);
            updateNotificationSoundToggle();
        }
    };

    if (notificationSoundToggle instanceof HTMLButtonElement) {
        notificationSoundToggle.addEventListener('click', async () => {
            if (notificationSoundEnabled) {
                notificationSoundEnabled = false;
                saveNotificationSoundPreference();
                document.removeEventListener('pointerdown', unlockNotificationSound);
                document.removeEventListener('keydown', unlockNotificationSound);
                updateNotificationSoundToggle();
                return;
            }

            const audioContext = getNotificationAudioContext();

            if (!audioContext) {
                return;
            }

            try {
                await audioContext.resume();

                if (audioContext.state !== 'running') {
                    throw new Error('Peramban belum mengaktifkan pemutaran audio.');
                }

                notificationSoundEnabled = true;
                saveNotificationSoundPreference();
                updateNotificationSoundToggle();
            } catch (error) {
                console.error('Bunyi notifikasi tidak dapat diaktifkan.', error);
            }
        });

        updateNotificationSoundToggle();

        if (notificationSoundEnabled) {
            document.addEventListener('pointerdown', unlockNotificationSound);
            document.addEventListener('keydown', unlockNotificationSound);
            unlockNotificationSound();
        }
    }

    const playNotificationSound = () => {
        if (!notificationSoundEnabled || !notificationAudioContext || notificationAudioContext.state !== 'running') {
            return;
        }

        const oscillator = notificationAudioContext.createOscillator();
        const volume = notificationAudioContext.createGain();

        oscillator.type = 'sine';
        oscillator.frequency.value = 880;
        volume.gain.setValueAtTime(0.08, notificationAudioContext.currentTime);
        volume.gain.exponentialRampToValueAtTime(0.001, notificationAudioContext.currentTime + 0.25);
        oscillator.connect(volume);
        volume.connect(notificationAudioContext.destination);
        oscillator.start();
        oscillator.stop(notificationAudioContext.currentTime + 0.25);
    };

    const refreshUnreadNotificationCount = async () => {
        if (document.visibilityState === 'hidden') {
            return;
        }

        const response = await fetch(unreadNotificationCount.dataset.countUrl, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Notifikasi gagal diperbarui (HTTP ${response.status}).`);
        }

        const payload = await response.json();

        if (
            !Number.isSafeInteger(payload.count)
            || payload.count < 0
            || !Number.isSafeInteger(payload.pending_review_count)
            || payload.pending_review_count < 0
        ) {
            throw new Error('Jumlah notifikasi yang diterima tidak valid.');
        }

        if (
            previousPendingReviewCount !== null
            && payload.pending_review_count > previousPendingReviewCount
        ) {
            playNotificationSound();
        }

        previousPendingReviewCount = payload.pending_review_count;
        unreadNotificationCount.textContent = payload.count > 99 ? '99+' : String(payload.count);
        unreadNotificationCount.hidden = payload.count === 0;
        unreadNotificationCount.setAttribute('aria-label', `${payload.count} notifikasi belum dibaca`);
        unreadNotificationCount.closest('a')?.setAttribute(
            'aria-label',
            `Notifikasi, ${payload.count} belum dibaca`,
        );
    };

    const refreshWithErrorLogging = () => {
        refreshUnreadNotificationCount().catch((error) => {
            console.error('Gagal memperbarui jumlah notifikasi:', error);
        });
    };

    window.setInterval(refreshWithErrorLogging, 60_000);
    document.addEventListener('visibilitychange', refreshWithErrorLogging);
    refreshWithErrorLogging();
}

const mobileMenuToggle = document.querySelector('[data-mobile-menu-toggle]');
const mobileMenuBackdrop = document.querySelector('[data-mobile-menu-close]');
const primaryNavigation = document.querySelector('#primary-navigation');

if (window.matchMedia('(max-width: 800px)').matches) {
    document.querySelectorAll('[data-dashboard-mobile-collapse]').forEach((disclosure) => {
        if (disclosure instanceof HTMLDetailsElement) {
            disclosure.open = false;
        }
    });
}

if (mobileMenuToggle && mobileMenuBackdrop && primaryNavigation) {
    const closeMobileMenu = (restoreFocus = false) => {
        document.body.classList.remove('mobile-menu-open');
        mobileMenuToggle.setAttribute('aria-expanded', 'false');
        mobileMenuToggle.setAttribute('aria-label', 'Buka menu');

        if (restoreFocus) {
            mobileMenuToggle.focus();
        }
    };

    mobileMenuToggle.addEventListener('click', () => {
        const isOpen = document.body.classList.contains('mobile-menu-open');

        if (isOpen) {
            closeMobileMenu(true);
            return;
        }

        document.body.classList.add('mobile-menu-open');
        mobileMenuToggle.setAttribute('aria-expanded', 'true');
        mobileMenuToggle.setAttribute('aria-label', 'Tutup menu');
        primaryNavigation.querySelector('a')?.focus();
    });

    mobileMenuBackdrop.addEventListener('click', () => {
        closeMobileMenu(true);
    });

    primaryNavigation.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('a')) {
            closeMobileMenu();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('mobile-menu-open')) {
            closeMobileMenu(true);
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 800) {
            closeMobileMenu();
        }
    });
}

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/service-worker.js').catch((error) => {
            console.error('Aplikasi tidak dapat disiapkan untuk pemasangan.', error);
        });
    });
}

const installButtons = document.querySelectorAll('[data-pwa-install]');
const installDialog = document.querySelector('[data-pwa-install-dialog]');
const installDialogCloseButtons = document.querySelectorAll('[data-pwa-install-close]');
let deferredInstallPrompt = null;

const isInstalledApp = window.matchMedia('(display-mode: standalone)').matches
    || window.navigator.standalone === true;

if (isInstalledApp) {
    installButtons.forEach((button) => {
        button.hidden = true;
    });
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
});

installButtons.forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    button.addEventListener('click', async () => {
        if (!deferredInstallPrompt) {
            if (installDialog instanceof HTMLDialogElement && !installDialog.open) {
                installDialog.showModal();
            }

            return;
        }

        const installPrompt = deferredInstallPrompt;
        deferredInstallPrompt = null;

        try {
            await installPrompt.prompt();
            await installPrompt.userChoice;
        } catch (error) {
            console.error('Dialog pemasangan aplikasi tidak dapat dibuka.', error);

            if (installDialog instanceof HTMLDialogElement && !installDialog.open) {
                installDialog.showModal();
            }
        }
    });
});

installDialogCloseButtons.forEach((button) => {
    button.addEventListener('click', () => {
        if (installDialog instanceof HTMLDialogElement && installDialog.open) {
            installDialog.close();
        }
    });
});

if (installDialog instanceof HTMLDialogElement) {
    installDialog.addEventListener('click', (event) => {
        if (event.target === installDialog) {
            installDialog.close();
        }
    });
}

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    installButtons.forEach((button) => {
        button.hidden = true;
    });
});
