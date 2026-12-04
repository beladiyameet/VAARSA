/**
 * VAARSA - Professional Order PDF Invoice Generator
 * Generates an elegant, high-resolution branded PDF invoice/receipt using jsPDF.
 */
function handlePdfDownload(event) {
    if (event && typeof event.preventDefault === 'function') {
        event.preventDefault();
    }

    if (typeof orderData === 'undefined' || !orderData) {
        console.error('Order data is missing.');
        alert('Order details could not be loaded for PDF export. Please refresh the page.');
        return;
    }

    // Capture the trigger button for micro-interaction feedback
    const targetBtn = (event && event.currentTarget) ||
                      (typeof window !== 'undefined' && window.event && window.event.target) ||
                      document.querySelector('.js-download-pdf-btn');

    let originalHtml = '';
    if (targetBtn && targetBtn.innerHTML) {
        originalHtml = targetBtn.innerHTML;
        targetBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Generating PDF...';
        targetBtn.style.pointerEvents = 'none';
    }

    try {
        const jsPDFClass = (window.jspdf && window.jspdf.jsPDF) || window.jsPDF;
        if (!jsPDFClass) {
            console.warn('jsPDF library not available in global scope; falling back to print dialog.');
            window.print();
            if (targetBtn && originalHtml) {
                targetBtn.innerHTML = originalHtml;
                targetBtn.style.pointerEvents = '';
            }
            return;
        }

        const doc = new jsPDFClass({
            orientation: 'portrait',
            unit: 'mm',
            format: 'a4'
        });

        const pageWidth = 210;
        const pageHeight = 297;
        const margin = 16;
        const contentWidth = pageWidth - (margin * 2);

        // Header Background Banner
        doc.setFillColor(38, 62, 39); // Deep Forest Green #263e27
        doc.rect(0, 0, pageWidth, 28, 'F');

        // Gold Accent Stripe
        doc.setFillColor(188, 134, 47); // Warm Gold #bc862f
        doc.rect(0, 28, pageWidth, 2, 'F');

        // Brand Title
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(18);
        doc.text('VAARSA', margin, 15);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(230, 222, 203);
        doc.text('100% PURE & CERTIFIED ORGANIC HERITAGE GOODS', margin, 21);

        // Right side: INVOICE / RECEIPT
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(255, 255, 255);
        doc.text('TAX INVOICE & RECEIPT', pageWidth - margin, 14, { align: 'right' });

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(230, 222, 203);
        const orderIdStr = '#' + (orderData.order_id || 'N/A');
        doc.text('Order ' + orderIdStr, pageWidth - margin, 20, { align: 'right' });

        let currentY = 38;

        // Meta Cards Box (Left: Customer, Right: Order Info)
        const boxWidth = (contentWidth - 6) / 2;
        const boxHeight = 36;

        // Left Box: Delivery & Customer Info
        doc.setFillColor(247, 245, 237); // Light cream #f7f5ed
        doc.roundedRect(margin, currentY, boxWidth, boxHeight, 3, 3, 'F');
        doc.setDrawColor(230, 222, 203);
        doc.roundedRect(margin, currentY, boxWidth, boxHeight, 3, 3, 'S');

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(9);
        doc.setTextColor(38, 62, 39);
        doc.text('CUSTOMER & DELIVERY DETAILS', margin + 4, currentY + 7);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(41, 51, 38);
        doc.text('Name: ' + (orderData.username || 'Customer'), margin + 4, currentY + 13);
        doc.text('Phone: ' + (orderData.phone || 'N/A'), margin + 4, currentY + 18);
        doc.text('Email: ' + (orderData.email || 'N/A'), margin + 4, currentY + 23);

        const addrLines = doc.splitTextToSize('Address: ' + (orderData.address || 'Standard Delivery'), boxWidth - 8);
        const maxAddrLines = addrLines.slice(0, 2);
        doc.text(maxAddrLines, margin + 4, currentY + 28);

        // Right Box: Order & Payment Info
        const rightBoxX = margin + boxWidth + 6;
        doc.setFillColor(247, 245, 237);
        doc.roundedRect(rightBoxX, currentY, boxWidth, boxHeight, 3, 3, 'F');
        doc.setDrawColor(230, 222, 203);
        doc.roundedRect(rightBoxX, currentY, boxWidth, boxHeight, 3, 3, 'S');

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(9);
        doc.setTextColor(38, 62, 39);
        doc.text('ORDER & PAYMENT DETAILS', rightBoxX + 4, currentY + 7);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(41, 51, 38);
        doc.text('Order ID: ' + orderIdStr, rightBoxX + 4, currentY + 13);
        doc.text('Order Date: ' + (orderData.order_date || 'N/A'), rightBoxX + 4, currentY + 18);

        const paymentMethodStr = orderData.payment_method === 'cod' ? 'Cash on Delivery (COD)' : (orderData.payment_method || 'Online');
        doc.text('Payment: ' + paymentMethodStr, rightBoxX + 4, currentY + 23);

        const paymentStatusStr = (orderData.payment_status || 'Pending').toUpperCase();
        doc.text('Payment Status: ' + paymentStatusStr, rightBoxX + 4, currentY + 28);

        currentY += boxHeight + 10;

        // Table Section Title
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(10);
        doc.setTextColor(38, 62, 39);
        doc.text('ORDER ITEMS', margin, currentY);
        currentY += 4;

        // Table Header Row
        const colItem = margin;
        const colQty = margin + contentWidth - 65;
        const colPrice = margin + contentWidth - 40;
        const colTotal = margin + contentWidth;

        doc.setFillColor(38, 62, 39);
        doc.roundedRect(margin, currentY, contentWidth, 8, 1.5, 1.5, 'F');

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(8.5);
        doc.setTextColor(255, 255, 255);
        doc.text('ITEM DESCRIPTION', colItem + 4, currentY + 5.5);
        doc.text('QTY', colQty, currentY + 5.5, { align: 'center' });
        doc.text('UNIT PRICE', colPrice, currentY + 5.5, { align: 'right' });
        doc.text('TOTAL', colTotal - 4, currentY + 5.5, { align: 'right' });

        currentY += 8;

        // Table Rows
        let grandTotal = 0;
        const items = Array.isArray(orderData.items) ? orderData.items : [];

        items.forEach((item, index) => {
            const qty = parseInt(item.quantity, 10) || 1;
            const price = parseFloat(item.total_price) || 0;
            const lineTotal = price * qty;
            grandTotal += lineTotal;

            const rowBg = (index % 2 === 0) ? 255 : 249;
            doc.setFillColor(rowBg, rowBg, (index % 2 === 0) ? 255 : 246);
            doc.rect(margin, currentY, contentWidth, 9, 'F');
            doc.setDrawColor(235, 230, 220);
            doc.line(margin, currentY + 9, margin + contentWidth, currentY + 9);

            doc.setFont('helvetica', 'bold');
            doc.setFontSize(8.5);
            doc.setTextColor(41, 51, 38);
            const itemName = (item.product_name || 'Product').substring(0, 48);
            doc.text(itemName, colItem + 4, currentY + 6);

            doc.setFont('helvetica', 'normal');
            doc.text(String(qty), colQty, currentY + 6, { align: 'center' });
            doc.text('Rs. ' + price.toFixed(2), colPrice, currentY + 6, { align: 'right' });

            doc.setFont('helvetica', 'bold');
            doc.text('Rs. ' + lineTotal.toFixed(2), colTotal - 4, currentY + 6, { align: 'right' });

            currentY += 9;
        });

        // Totals Box
        currentY += 4;
        const totalsWidth = 72;
        const totalsX = margin + contentWidth - totalsWidth;

        doc.setFillColor(255, 255, 255);
        doc.setDrawColor(230, 222, 203);
        doc.roundedRect(totalsX, currentY, totalsWidth, 22, 2, 2, 'FD');

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8.5);
        doc.setTextColor(119, 119, 107);
        doc.text('Items Subtotal:', totalsX + 4, currentY + 6);
        doc.setTextColor(41, 51, 38);
        doc.text('Rs. ' + grandTotal.toFixed(2), totalsX + totalsWidth - 4, currentY + 6, { align: 'right' });

        doc.setTextColor(119, 119, 107);
        doc.text('Delivery & Handling:', totalsX + 4, currentY + 11);
        doc.setTextColor(38, 62, 39);
        doc.setFont('helvetica', 'bold');
        doc.text('FREE', totalsX + totalsWidth - 4, currentY + 11, { align: 'right' });

        // Grand Total Row
        doc.setFillColor(38, 62, 39);
        doc.rect(totalsX, currentY + 14, totalsWidth, 8, 'F');
        doc.setTextColor(255, 255, 255);
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(9.5);
        doc.text('Grand Total:', totalsX + 4, currentY + 19.5);
        doc.text('Rs. ' + grandTotal.toFixed(2), totalsX + totalsWidth - 4, currentY + 19.5, { align: 'right' });

        currentY += 32;

        // Trust badge / Note
        doc.setDrawColor(188, 134, 47);
        doc.setLineWidth(0.5);
        doc.line(margin, currentY, margin + contentWidth, currentY);
        currentY += 6;

        doc.setFont('helvetica', 'italic');
        doc.setFontSize(8);
        doc.setTextColor(119, 119, 107);
        doc.text('Thank you for choosing Vaarsa! Your order is backed by our authentic purity guarantee.', margin, currentY);
        doc.text('For queries or support, reach us at support@vaarsa.com or visit www.vaarsa.com', margin, currentY + 4.5);

        // Footer Brand Mark
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(7.5);
        doc.setTextColor(188, 134, 47);
        doc.text('VAARSA ORGANIC GOODS • VERIFIED ORDER RECEIPT', pageWidth / 2, pageHeight - 8, { align: 'center' });

        // Download the generated PDF
        const filename = 'Vaarsa_Order_' + (orderData.order_id || 'Receipt') + '.pdf';
        doc.save(filename);

        if (targetBtn && originalHtml) {
            targetBtn.innerHTML = '<i class="fa-solid fa-circle-check"></i> Downloaded!';
            setTimeout(() => {
                targetBtn.innerHTML = originalHtml;
                targetBtn.style.pointerEvents = '';
            }, 2500);
        }
    } catch (err) {
        console.error('Error generating PDF:', err);
        alert('Could not render PDF. Opening print dialog instead.');
        window.print();
        if (targetBtn && originalHtml) {
            targetBtn.innerHTML = originalHtml;
            targetBtn.style.pointerEvents = '';
        }
    }
}
