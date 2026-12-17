(function($){
  $(document).ready(function(){

    var $anoField          = getElementFor('ano');
    var $instituicaoField  = getElementFor('instituicao');
    var $escolaField       = getElementFor('escola');
    var $cursoField        = getElementFor('curso');
    var $serieField        = getElementFor('serie');
    var $turmaField        = getElementFor('turma');
    var $matriculaField    = getElementFor('matricula');

    var fieldValue = function($field) {
      if (!$field || !$field.length) {
        return '';
      }

      return $field.val();
    };

    var handleGetMatriculas = function(response) {
      var selectOptions = jsonResourcesToSelectOptions(response['options']);
      updateSelect($matriculaField, selectOptions, "Selecione uma matricula");
    }

    var updateMatriculas = function(){
      resetSelect($matriculaField);

      var ano = fieldValue($anoField);
      var cursoId = fieldValue($cursoField);
      var turmaId = fieldValue($turmaField);

      if (!ano || (!cursoId && !turmaId)) {
        $matriculaField.change();
        return;
      }

      if ((turmaId && $turmaField && !$turmaField.is(':enabled')) || (!turmaId && $cursoField && !$cursoField.is(':enabled'))) {
        $matriculaField.change();
        return;
      }

      $matriculaField.children().first().html('Aguarde carregando...');

      var data = {
        ano             : ano,
        instituicao_id  : fieldValue($instituicaoField),
        escola_id       : fieldValue($escolaField),
        curso_id        : cursoId,
        turma_id        : turmaId
      };

      if (!turmaId) {
        data.serie_id = fieldValue($serieField);
      }

      var urlForGetMatriculas = getResourceUrlBuilder.buildUrl('/module/DynamicInput/Matricula',
                                                               'matriculas', data);

      var options = {
        url      : urlForGetMatriculas,
        dataType : 'json',
        success  : handleGetMatriculas
      };

      getResources(options);

      $matriculaField.change();
    };

    if ($turmaField && $turmaField.length) {
      $turmaField.change(updateMatriculas);
    }

    if ($cursoField && $cursoField.length) {
      $cursoField.change(updateMatriculas);
    }

  }); // ready
})(jQuery);
