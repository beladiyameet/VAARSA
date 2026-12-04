function downloadOrderDetails(order) {
     const content = `
Order Confirmation

Username: ${order.username}

Order ID: ${order.id}
Products: ${order.product_names}
Quantity: ${order.quantity ?? 'N/A'}
Total Price: ₹${order.total_price}
Payment Method: ${order.payment_method}
Payment Status: ${order.payment_status}
Order Date: ${order.order_date}

Email: ${order.email}
Address: ${order.address}
Phone: ${order.phone}
`;

     const blob = new Blob([content], { type: "text/plain;charset=utf-8" });
     const link = document.createElement("a");
     link.href = URL.createObjectURL(blob);
     link.download = `Order_Confirmation_${order.id}.txt`;
     document.body.appendChild(link);
     link.click();
     document.body.removeChild(link); // Clean up
     console.log("download_order.js loaded"); // test

}
