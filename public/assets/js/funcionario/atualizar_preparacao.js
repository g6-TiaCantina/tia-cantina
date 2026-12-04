document.addEventListener('DOMContentLoaded', function () {

    const intervalo = 30000;

    setInterval(function () {

        if (document.visibilityState === 'visible') {
            window.location.reload();
        }

    }, intervalo);

});