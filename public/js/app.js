document.querySelectorAll('.category-toggle').forEach(header => {
    header.addEventListener('click', (e) => {
        e.stopPropagation();
        header.parentElement.classList.toggle('expanded');
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const scrollBtn = document.getElementById('scroll-to-index-btn');
    const indexSection = document.getElementById('indice-terminos');
    if (scrollBtn && indexSection) {
        window.addEventListener('scroll', () => {
            scrollBtn.style.display = (window.pageYOffset > indexSection.offsetTop) ? 'flex' : 'none';
        });
    }
});

var tinyCounter = 0;
function iniciarTiny($contenedor) {
    if (typeof tinymce === 'undefined') {
        console.error('TinyMCE no cargó. Revisa tu conexión o la pestaña Network en F12.');
        return;
    }

    $contenedor.find('textarea').each(function () {
        var el = this;
        if (!el.id) el.id = 'tiny_field_' + (++tinyCounter);
        if (tinymce.get(el.id)) return;
        var esRegla = $(el).closest('.lista-reglas').length > 0;
        tinymce.init({
            target: el,
            height: esRegla ? 160 : 220,
            menubar: false,
            branding: false,
            promotion: false,
            plugins: 'lists link code',
            toolbar: 'undo redo | bold italic underline | bullist numlist | link code | removeformat'
        });
    });
}

function destruirTiny($contenedor) {
    if (typeof tinymce === 'undefined') return;
    $contenedor.find('textarea').each(function () {
        if (!this.id) return;
        var ed = tinymce.get(this.id);
        if (ed) ed.remove();
    });
}

$(document).on('click', '.btn-paginador', function (e) {
    e.preventDefault();
    $('#anexo-3').load(window.location.pathname + '?p=' + $(this).data('page') + ' #anexo-3 > *');
});

$(document).on('click', '.btn-editar-termino, .btn-cancelar-edicion', function () {
    var card = $(this).closest('.term-block');
    var form = card.find('.form-editar-termino');

    card.find('.term-details, .form-editar-termino').toggle();

    if (form.is(':visible')) {
        var sel = card.find('.enhanced-multi-select');
        if (!sel.hasClass('select2-hidden-accessible')) sel.select2({ width: '100%' });
        iniciarTiny(form);
    } else {
        destruirTiny(form);
    }
});

$('#btn-nuevo-termino').on('click', function () {
    var box = $('#form-nuevo-termino').show();
    var sel = box.find('.enhanced-multi-select');
    if (!sel.hasClass('select2-hidden-accessible')) sel.select2({ width: '100%' });
    iniciarTiny(box);
    box[0].scrollIntoView({ behavior: 'smooth' });
});

$('#btn-cancelar-nuevo').on('click', function () {
    var box = $('#form-nuevo-termino');
    destruirTiny(box);
    box.hide();
});

$('#new-category').on('change', function () {
    var subs = ($(this).data('mapa') || {})[this.value] || {};
    var subSel = $('#new-subcategory').empty();

    $.each(subs, function (sub) {
        subSel.append(new Option(sub || '(Sin subcategoría)', sub));
    });

    subSel.trigger('change');
});

$('#new-subcategory').on('change', function () {
    var cat = $('#new-category').val();
    var sub = $(this).val();
    var lista = (($('#new-category').data('mapa') || {})[cat] || {})[sub] || [];
    var afterSel = $('#new-after').empty();

    $.each(lista, function (_, t) {
        afterSel.append(new Option(t.nombre, t.id));
    });
});

$('input[name="position"]').on('change', function () {
    $('#new-after').toggle(this.value === 'despues_de');
});

var idxRegla = 1000;
$(document).on('click', '.btn-agregar-regla', function () {
    var c = $(this).data('campo'), i = idxRegla++;
    var $lista = $(this).siblings('.lista-reglas');
    $lista.append(`
        <div class="fila-regla">
            <div class="fila-flex">
                <textarea name="${c}[${i}][text]" rows="2"></textarea>
                <button type="button" class="btn-oro btn-agregar-subregla" data-campo="${c}" data-idx="${i}">+</button>
                <button type="button" class="btn-rojo btn-quitar">X</button>
            </div>
            <div class="sub-rules-container"></div>
        </div>`);
    iniciarTiny($lista.children().last());
});

$(document).on('click', '.btn-agregar-subregla', function () {
    var c = $(this).data('campo'), i = $(this).data('idx');
    var $cont = $(this).closest('.fila-regla').find('.sub-rules-container');
    $cont.append(`
        <div class="fila-flex subfila">
            <textarea name="${c}[${i}][subrules][]" rows="1"></textarea>
            <button type="button" class="btn-rojo btn-quitar">X</button>
        </div>`);
    iniciarTiny($cont.children().last());
});

$(document).on('click', '.btn-agregar-ejemplar', function () {
    $(this).siblings('.lista-ejemplares').append(`
        <div class="fila-flex">
            <input type="text" name="ejemplar[]" maxlength="32" pattern="[A-Za-z0-9]{32}" title="Debe tener 32 letras o números">
            <button type="button" class="btn-rojo btn-quitar">X</button>
        </div>`);
});

$(document).on('click', '.btn-quitar', function () {
    var $fila = $(this).closest('.fila-regla, .fila-flex');
    destruirTiny($fila);
    $fila.remove();
});

$(document).on('submit', '.form-editar-termino, .form-nuevo', function (e) {
    if (typeof tinymce !== 'undefined') {
        tinymce.triggerSave();
    }

    var vistos = [];
    $(this).find('input[name="ejemplar[]"]').each(function () {
        var v = this.value.trim();
        if (v && vistos.includes(v)) {
            e.preventDefault();
            alert('El ejemplar "' + v + '" está repetido.');
            return false;
        }
        if (v) vistos.push(v);
    });
});

$('#btn-editar-orden').on('click', function () {
    $(this).hide();
    $('#form-orden-tabla').css('display', 'inline-flex');
    $('#tabla-anexo1-body').addClass('editando-orden');

    Sortable.create(document.getElementById('tabla-anexo1-body'), {
        animation: 150
    });
});

$('#btn-cancelar-orden').on('click', function () {
    location.hash = 'anexo-1';
});

$('#form-orden-tabla').on('submit', function () {
    var orden = [];
    $('#tabla-anexo1-body tr').each(function () {
        orden.push($(this).data('id'));
    });
    $('#input-orden-tabla').val(orden.join(','));
});

$('#btn-editar-metadatos').on('click', function () {
    $(this).hide();
    $('#metadata-view').hide();
    $('#form-editar-metadatos').show();
});

$('#btn-cancelar-metadatos').on('click', function () {
    $('#form-editar-metadatos').hide();
    $('#metadata-view').show();
    $('#btn-editar-metadatos').show();
});

$(document).on('click', '.btn-agregar-nota', function () {
    var $lista = $(this).siblings('.lista-notas');
    $lista.append(`
        <div class="fila-flex nota-card">
            <textarea name="notes[]" class="nota-item" rows="2"></textarea>
            <button type="button" class="btn-basura btn-quitar" title="Eliminar"><i class="fas fa-trash"></i></button>
        </div>`);
    iniciarTiny($lista.children().last());
});