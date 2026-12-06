<?php

include_once( $_SERVER['DOCUMENT_ROOT'] ."/php/inc.func.php" );
?>


<div style="height:100%;margin: 0px 0px 0px 5px;">

    <?php
    echo_err();
    echo_res();
    ?>
    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Ganti Password  </h1>
        </div>
        <div class="panel-body">
            <div class="row m-b-md ">
                <div class="col-xs-5">
                <form name='form'>
                    <div class="form-group">
                        <label>Password baru:</label>
                        <input data-ng-model='user.password' type="password" name='password' placeholder='Masukkan password' required class="form-control">
                        <span ng-show="form.password.$error.required">Mohon isi!</span>
                    </div>
                    <div class="form-group">
                        <label>Ulangi Password baru:</label>
                        <input ng-model='user.password_verify' type="password" name='confirm_password' placeholder='Ulangi password' required data-password-verify="user.password" class="form-control">
                        <span ng-show="form.confirm_password.$error.required">
                            Mohon isi!</span>
                        <span ng-show="form.confirm_password.$error.passwordVerify">
                            Password Tidak Sama!</span>
                    </div>
                </form>
                </div>
            </div>
            <div class="row m-l-lg">
                <button class="btn btn-primary" ng-click="savePassword()" ng-disabled="!(form.password.$valid && form.confirm_password.$valid)">Simpan</button>
            </div>
        </div>
    </div>
