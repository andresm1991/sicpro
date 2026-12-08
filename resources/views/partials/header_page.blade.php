<header class="header">
    <div class="container-fluid">
        <div class="row d-flex align-items-center">
            <div class="col-8 ">
                @if (request()->routeIs('home'))
                    <div class="text-white header-text">Bienvenido al Sistema de Control de Proyectos </div>
                @else
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb custom-breadcrumb text-uppercase">
                            @isset($breadcrumbs)
                                @foreach ($breadcrumbs as $breadcrumb)
                                    @if (!$loop->last)
                                        <!-- Si no es el último, es un enlace -->
                                        <li class="breadcrumb-item header-text">
                                            <a href="{{ $breadcrumb['url'] }}">{{ $breadcrumb['name'] }}</a>
                                        </li>
                                    @else
                                        <!-- Si es el último, es el actual -->
                                        <li class="breadcrumb-item header-text active" aria-current="page">
                                            {{ $breadcrumb['name'] }}</li>
                                    @endif
                                @endforeach
                            @endisset


                        </ol>
                    </nav>

                    {{--  <a href="{{ isset($back_route) ? $back_route : route('home') }}"
                        class="text-decoration-none text-white">
                        <i class="fa-solid fa-arrow-left-from-line fa-2x"></i> <span
                            class="text-white header-text text-capitalize">{{ isset($title_page) ? $title_page : 'Bienvenido al Sistema de Control de Proyectos' }}</span></a>
                            --}}
                @endif

            </div>

            <div class="col-2 d-flex justify-content-end">
                {{-- El perfil Cliente no recibe notificaciones internas: sin campanita. --}}
                @unless (auth()->user()->esCliente())
                    @include('partials.notificaciones')
                @endunless
            </div>

            <div class="col-2">
                <div class="profile">

                    <div class="user  mt-3">
                        <h3>{{ auth()->user()->nombre }}</h3>
                        <p></p>
                    </div>
                    <div class="img-box">
                        <img src="{{ asset('images/usuario.png') }}" alt="some user image">
                    </div>
                    <div class="menu">
                        <ul>
                            <li><a href="{{ route('perfil.show') }}"><i class="fa-light fa-user"></i>&nbsp;Perfil</a>
                            </li>
                            <li><a href="{{ route('logout') }}"
                                    onclick="event.preventDefault(); document.getElementById('logout-form').submit();"><i
                                        class="fa-light fa-arrow-right-from-bracket"></i>&nbsp;Cerrar
                                    Sesión</a>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="d-none">
                                    @csrf
                                </form>
                            </li>
                        </ul>
                    </div>
                </div>

            </div>

        </div>
    </div>
</header>
