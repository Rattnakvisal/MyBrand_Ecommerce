function changeQty(id, delta) {
  const input = document.querySelector(`input[data-id="${id}"]`);
  let qty = parseInt(input.value) + delta;
  qty = Math.max(1, Math.min(qty, input.max));
  input.value = qty;
  updateCart(id, qty);
}

function updateCart(id, qty) {
  fetch("cart.php", {
    method: "POST",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
    },
    body: new URLSearchParams({
      action: "update",
      product_id: id,
      quantity: qty,
    }),
  })
    .then((r) => r.json())
    .then((d) => {
      document.getElementById("summarySubtotal").textContent =
        Number(d.subtotal || 0).toFixed(2);
      document.getElementById("summaryTax").textContent = Number(d.tax || 0).toFixed(2);
      document.getElementById("summaryTotal").textContent = Number(d.total || 0).toFixed(2);
      // Keep navbar cart badge synchronized after quantity edits
      if (d.cart_count !== undefined) {
        document.querySelectorAll(".cart-count").forEach((el) => (el.textContent = d.cart_count));
        const badge = document.getElementById("cartCount");
        if (badge) badge.textContent = d.cart_count;
      }
    });
}

function removeItem(id) {
  if (!confirm("Remove this item?")) return;
  fetch("cart.php", {
    method: "POST",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
    },
    body: new URLSearchParams({
      action: "remove",
      product_id: id,
    }),
  }).then(() => location.reload());
}
