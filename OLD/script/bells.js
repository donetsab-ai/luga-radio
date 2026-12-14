    $(document).on('click', '#show_all_city_freq', function(event) {
        if ($('.radio_freq').css('max-height') == '190px') {
            $('.radio_freq').css('max-height','inherit');    
            $(this).text('Скрыть список');
        }else{
            $('.radio_freq').css('max-height','190px');
            $(this).text('Показать все города');
        }
        
    });

    $(document).on('click', '#show_all_channels', function(event) {
        if ($('.radio_channels').css('max-height') == '474px') {
            $('.radio_channels').css('max-height','inherit');    
            $(this).text('Скрыть список');
        }else{
            $('.radio_channels').css('max-height','474px');
            $(this).text('Показать все каналы');
        }
        
    });

    if ($.support.pjax) {
      $(document).on('click', 'a[data-pjax]', function(event) {
        $.pjax.click(event, {container: '#main_content'});
        $("html, body").animate({ scrollTop: 0 }, 0);
      })
    }
   
    var g_bot = false;
    var g_radioid = 0;
    
    var g_local_find_song = "Найти песню";var g_local_not_detect = "Определение песен временно недоступно";var g_local_find_vk = "Найти в ВК";var g_local_find_ya = "Найти в Яндекс.Музыке";var g_local_find_zv = "Найти в Сбер.Звук";
    d = new Date();
    var g_server_time = 1723547466;
    var g_delta_time = g_server_time - Math.floor(d.getTime()/1000);
    if (g_delta_time<0){
        g_delta_time = Math.ceil(g_delta_time/60)*60;
    }else{
        g_delta_time = Math.floor(g_delta_time/60)*60;
    }
    var g_hls = false;    var g_volume = 74; 
    var g_showcover = 1;
    var g_stationid = 518;
    var autoplay = false;

    var iOS = !!navigator.platform && /iPad|iPhone|iPod/.test(navigator.platform);

    var Android = !!navigator.platform && /linux arm|android/i.test(navigator.platform);
        

    if (g_hls){
        console.log('hls');
        //это hls
        var g_hls_radio = document.getElementById('hls_radio');
        if(Hls.isSupported()){
            console.log(1);
            g_hls_radio.volume = g_volume/100;
            g_hls_radio.addEventListener('error', function failed(e) {
                 $.ajax({
                    type: "GET",
                    dataType: "json",
                    cache: false,
                    url: '/logger_badlink.php?station=518',
                    data:{},
                    success: function(data) {

                    }
                });
            }, true);

            var hls = new Hls();
            hls.loadSource('https://www.liveradio.es/http://91.200.41.23:8000/192.mp3');
            hls.attachMedia(g_hls_radio);
            hls.on(Hls.Events.MANIFEST_PARSED,function()
            {
                if (autoplay){
                    const playedPromise = g_hls_radio.play();;

                     if (playedPromise) {
                         playedPromise.catch(function failed(e){
                             if (e.name === 'NotAllowedError' || e.name === 'NotSupportedError') {
                                //в браузере запрещено автовоспроизведение поэтому показываем подсказку
                                 $('#play_btn').attr('src','/images/play2.png');
                                 $('#play_btn').addClass('animated_btn');
                                 is_play = false;
                             }
                         });
                     }    
                }else{
                    $('#play_btn').attr('src','/images/play2.png');
                    $('#play_btn').addClass('animated_btn');
                    is_play = false;
                }
                
            });
        }else if (g_hls_radio.canPlayType('application/vnd.apple.mpegurl')) {
            console.log(2);
            g_hls_radio.src = "https://www.liveradio.es/http://91.200.41.23:8000/192.mp3";
            if (Android || iOS) {
                $('#play_btn').attr('src','/images/play2.png');
                // $('#play_btn_hint').show();
                $('#play_btn_hint').css('display','inline-block');
            }
        }
        if (!Android  && !iOS) {
            playradio("https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","LUGA RADIO","","518","lugaradio","192","128","club","0");
            $('#play_btn').attr('src','/images/pause2.png');
            
        }
    }else if (Android || iOS) {
        console.log('mobile');
        $('#play_btn').attr('src','/images/play_loader.svg');
        var g_audio_html5 = new Audio();
        g_audio_html5.volume = g_volume/100;
        g_audio_html5.src = "https://www.liveradio.es/http://91.200.41.23:8000/192.mp3";
        g_audio_html5.load();
        
        g_audio_html5.oncanplay = function() {
            // $('#play_btn').css('visibility','visible');
            $('#play_btn').attr('src','/images/play2.png');
            // $('#play_btn_hint').show();
            $('#play_btn_hint').css('display','inline-block');
        };

        g_audio_html5.canplaythrough = function(){
            $('#play_btn').attr('src','/images/play2.png');
            // $('#play_btn_hint').show();
            $('#play_btn_hint').css('display','inline-block');
        }
    }else{
        console.log('general');
        $('#play_btn').attr('src','/images/play_loader.svg');

                        var g_proxy = false;
                var g_audio_html5 = new Audio();
                g_audio_html5.src = "https://www.liveradio.es/http://91.200.41.23:8000/192.mp3";
                g_audio_html5.volume = g_volume/100;

                g_audio_html5.addEventListener('error', function failed(e) {
                     $.ajax({
                        type: "GET",
                        dataType: "json",
                        cache: false,
                        url: '/logger_badlink.php?station=518&result=bad',
                        data:{},
                        success: function(data) {

                        }
                    });
                }, true);

                g_audio_html5.addEventListener('canplay', function failed(e) {
                     $.ajax({
                        type: "GET",
                        dataType: "json",
                        cache: false,
                        url: '/logger_badlink.php?station=518&result=good',
                        data:{},
                        success: function(data) {

                        }
                    });
                }, true);

                
        
        if (g_proxy) {
            console.log('proxy');
            playradio("https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","LUGA RADIO","","518","lugaradio","192","128","club","0");
            is_play = false;
            function playtimeout() {
                playstop();
            }
            setTimeout(playtimeout, 2000);
        }else{
            console.log('no proxy');
            if (autoplay){
                const playedPromise = g_audio_html5.play();
                 playradio("https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","LUGA RADIO","","518","lugaradio","192","128","club","0");

                if (playedPromise) {
                     playedPromise.then(function() {
                         $('#play_btn').attr('src','/images/pause2.png');
                     }).catch(function failed(e){
                         if (e.name === 'NotAllowedError' || e.name === 'NotSupportedError') {
                            //в браузере запрещено автовоспроизведение поэтому показываем подсказку
                             $('#play_btn').attr('src','/images/play2.png');
                                                              $('#play_btn').addClass('animated_btn');
                                                          is_play = false;
                         }
                     });
                }
            }else{
                playradio("https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","https://www.liveradio.es/http://91.200.41.23:8000/192.mp3","LUGA RADIO","","518","lugaradio","192","128","club","0");
                $('#play_btn').attr('src','/images/play2.png');
                $('#play_btn').addClass('animated_btn');
                is_play = false;
            }
           	
        }
    }

    //ads on play
    /*$(document).ready(function() {
        $('#play_btn').click(function() {
            if ($(this).attr('src') != '/images/play2.png') {
                console.log('show add');
                window.yaContextCb.push(()=>{
                    Ya.Context.AdvManager.render({
                        "blockId": "R-A-248102-33",
                        "type": "fullscreen",
                        "platform": "desktop"
                    })
                });
            }
        });
    });*/


    $('#play_btn').on('click',playstop);
