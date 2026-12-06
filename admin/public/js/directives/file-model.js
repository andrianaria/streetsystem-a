/**
 * Created by Ria on 19/12/2016.
 */

angular.module('RollRock').directive('fileModel', ['$parse', function ($parse) {
    return {
        restrict: 'A',
        link: function(scope, element, attrs) {
            var model, modelSetter, changeHandler;

            attrs.$observe('fileModel', function(fileModel){
                model = $parse(attrs.fileModel);
                modelSetter = model.assign;
            });
            attrs.$observe('fileChange', function(fileChange){
                if (fileChange) changeHandler = $parse(fileChange);
            });

            element.bind('change', function(){
                scope.$apply(function(){
                    var file = element[0].files[0];
                    try {
                        modelSetter(scope, file);
                    } catch (e) {
                        modelSetter(scope.$parent, file);
                    }
                    if (changeHandler) {
                        changeHandler(scope, { $file: file });
                    }
                });
            });
        }
    };
}]);
