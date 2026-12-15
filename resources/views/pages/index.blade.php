@extends('layouts.shop')

@section('hero')
    @include('partials.hero', ['showHeroItem' => true])
@endsection

@section('content')
    @include('partials.blogs')
    @include('partials.about')
    @include('partials.brands')

    <!-- Ünnepi nyitvatartás modal -->
    <div id="holidayHoursOverlay" style="display: none;">
        <div id="holidayHoursBox">
            <img src="{{ asset('static_media/unnepi_nyitvatartas_2026.webp') }}" alt="Ünnepi nyitvatartás">
            <button type="button" id="holidayHoursClose">Bezárás</button>
        </div>
    </div>

    <style>
        #holidayHoursOverlay {
            position: fixed;
            inset: 0;
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            background-color: rgba(0, 0, 0, 0.35);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            padding: 20px;
        }

        #holidayHoursOverlay.holiday-hidden {
            display: none !important;
        }

        #holidayHoursBox {
            position: relative;
            max-width: 600px;
            width: 100%;
        }

        #holidayHoursBox img {
            width: 100%;
            height: auto;
            border-radius: 8px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.5);
            display: block;
        }

        #holidayHoursClose {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 10;
            border: none;
            border-radius: 50px;
            padding: 8px 20px;
            background: #1a1a1a;
            color: #fff;
            font-size: 15px;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.4);
        }

        #holidayHoursClose:hover {
            background: #000;
        }
    </style>
@endsection

@section('scripts')
    <script>
        (function () {
            const COOKIE_NAME = 'holiday_hours_2026_dismissed';
            const COOKIE_DAYS = 365;

            function getCookie(name) {
                const escaped = name.replace(/[.$?*|{}()\[\]\\\/\+^]/g, '\\$&');
                const match = document.cookie.match(new RegExp('(?:^|; )' + escaped + '=([^;]*)'));
                return match ? decodeURIComponent(match[1]) : null;
            }

            function setCookie(name, value, days) {
                const date = new Date();
                date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
                document.cookie = name + '=' + encodeURIComponent(value) + ';expires=' + date.toUTCString() + ';path=/;SameSite=Lax';
            }

            document.addEventListener('DOMContentLoaded', function () {
                const overlay = document.getElementById('holidayHoursOverlay');
                const closeBtn = document.getElementById('holidayHoursClose');
                if (!overlay || !closeBtn) {
                    return;
                }

                if (getCookie(COOKIE_NAME) === '1') {
                    return;
                }

                overlay.classList.remove('holiday-hidden');
                overlay.style.display = 'flex';
                document.body.style.overflow = 'hidden';

                function closeModal() {
                    setCookie(COOKIE_NAME, '1', COOKIE_DAYS);
                    overlay.style.display = 'none';
                    document.body.style.overflow = '';
                }

                closeBtn.addEventListener('click', closeModal);

                overlay.addEventListener('click', function (e) {
                    if (e.target === overlay) {
                        closeModal();
                    }
                });

                document.addEventListener('keydown', function onEsc(e) {
                    if (e.key === 'Escape' && overlay.style.display !== 'none') {
                        closeModal();
                        document.removeEventListener('keydown', onEsc);
                    }
                });
            });
        })();
    </script>
@endsection

