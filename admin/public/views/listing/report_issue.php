<div style="height:100%;margin: 0px 0px 0px 5px;">


    <div class="panel panel-default">
        <div class="panel-heading">
            <h1 class="panel-title"> Lapor Masalah  </h1>
        </div>

        <div class="panel-body">

        <div class="col-sm-12" >

           <p>Laporkan masalah / issue di outlet. Laporan ini akan dikirim ke Owner. (Misal : Lampu ada yang mati, sushi mat harus diganti, kulkas rusak, dll)</p>
            <label>Isi Laporan:</label>
            <textarea ng-model="reportissue" style=" width: 100%; height: 300px;"></textarea>

            <button class="btn btn-default" ng-click="emailIssue()">Kirim</button>


        </div>

        </div>
    </div>
