window.addEventListener('load', function () {
    setTimeout(function () {
        window.print();
    }, 250);
});

window.addEventListener('afterprint', function () {
    try {
        window.close();
    } catch (e) {}
});