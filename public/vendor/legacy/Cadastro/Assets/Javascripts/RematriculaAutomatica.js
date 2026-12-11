(function($){
  $(document).ready(function(){

    $j('#ano').closest('tr').show();

    var $escolaField = getElementFor('escola');
    var $anoField = getElementFor('ano');
    var $anoLetivoField = getElementFor('ano_letivo');
    var anoAnterior = null;
    var anoDestino = null;

    var selecionarAnoDestino = function() {
      if (!anoDestino || !$anoLetivoField.length) {
        return;
      }

      var destino = String(anoDestino);

      if (!$anoLetivoField.find('option[value="' + destino + '"]').length) {
        return;
      }

      if ($anoLetivoField.val() !== destino) {
        $anoLetivoField.val(destino).change();
      }
    };

    var aplicarAnoAnterior = function() {
      if (!anoAnterior || !$anoField.length) {
        return;
      }

      var anterior = String(anoAnterior);

      if ($anoField.val() !== anterior) {
        $anoField.val(anterior).change();
      }
    };

    var handleGetEscolaAnoLetivo = function(response) {
      anoAnterior = response.ano_anterior || response.ano || null;
      anoDestino = response.ano_destino || null;

      aplicarAnoAnterior();
      selecionarAnoDestino();
    };

    var updateEscolaAnoLetivo = function(){
      if (!$escolaField.val()) {
        anoAnterior = null;
        anoDestino = null;
        return;
      }

      var urlForGetEscolaAnoLetivo = getResourceUrlBuilder.buildUrl('/module/Api/escola', 'escola-ano-letivo', {
        escola_id : $escolaField.val()
      });

      var options = {
        url : urlForGetEscolaAnoLetivo,
        dataType : 'json',
        success  : handleGetEscolaAnoLetivo
      };

      getResources(options);
    };

    $j(document).ajaxSuccess(function(event, xhr, settings) {
      if (!settings.url || settings.url.indexOf('/module/DynamicInput/AnoLetivo') === -1) {
        return;
      }

      selecionarAnoDestino();
    });

    $escolaField.change(updateEscolaAnoLetivo);

    updateEscolaAnoLetivo();

  }); // ready
})(jQuery);
