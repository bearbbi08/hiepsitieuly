'use strict';

const coinFormat = new Intl.NumberFormat('vi-VN');
for (const form of document.querySelectorAll('form[data-coin-per-pack][data-diamond-per-pack]')) {
    const input = form.elements.namedItem('packs');
    const output = form.querySelector('[data-coin-total]');
    const coins = Number(form.dataset.coinPerPack);
    const diamonds = Number(form.dataset.diamondPerPack);
    if (!input || !output || !Number.isSafeInteger(coins) || !Number.isSafeInteger(diamonds)) continue;

    const update = () => {
        const count = input.valueAsNumber;
        output.textContent = Number.isSafeInteger(count) && count >= 1 && count <= Number(input.max)
            ? `Trừ ${coinFormat.format(coins * count)} Coin HSO · Nhận ${coinFormat.format(diamonds * count)} kim cương`
            : '';
    };
    input.addEventListener('input', update);
    update();
}
