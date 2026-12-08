<?php

namespace App\Http\Controllers;

use Throwable;
use App\Models\User;
use App\Models\Proyecto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use App\Constants\MessagesConstant;
use App\Services\LogService;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\UserStoreRequest;
use App\Http\Requests\UserUpdateRequest;
use App\Http\Requests\PerfilUserUpdateRequest;

class UserController extends Controller
{

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $title_page = 'Sistema - Usuario';
        $back_route = route('sistema.index');
        $users = User::with('roles')->orderBy('nombre', 'asc')->paginate(15);

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Sistema', 'url' => route('sistema.index')],
            ['name' => 'Usuarios', 'url' => ''] // Último breadcrumb no tiene URL, es el actual
        ];

        return view('user.index', compact('title_page', 'breadcrumbs', 'users'));
    }

    public function perfil()
    {
        $user = Auth::user();
        $title_page = 'Mi Perfil';

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Sistema', 'url' => route('sistema.index')],
            ['name' => 'Usuarios', 'url' => ''] // Último breadcrumb no tiene URL, es el actual
        ];

        return view('user.perfil', compact('user', 'title_page', 'breadcrumbs'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $title_page = 'Usuario - Nuevo';
        $user = new User();
        $roles = Role::all()->pluck('name', 'id');

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Usuarios', 'url' => route('sistema.users.index')],
            ['name' => 'Nuevo', 'url' => ''] // Último breadcrumb no tiene URL, es el actual
        ];

        return view('user.create', compact('title_page', 'breadcrumbs', 'user', 'roles'))
            ->with($this->datosAccesoCliente(null));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(UserStoreRequest $request)
    {
        DB::beginTransaction();
        try {
            $parametros = [
                'nombre' => $request->get('nombres'),
                'usuario' => $request->get('usuario'),
                'correo' => $request->get('email'),
                'telefono' => $request->get('telefono'),
                'clave' => bcrypt($request->get('password')),
                'activo' => $request->get('activo'),
            ];

            $user = User::create($parametros);
            if ($user->roles()->sync($request->get('perfil'))) {
                $this->sincronizarAccesoCliente($user, $request);
                $rolesAsignados = Role::whereIn('id', (array) $request->get('perfil'))->pluck('name')->toArray();
                LogService::auditar(
                    'crear',
                    'user',
                    $user->id,
                    'Se creó el usuario ' . $user->usuario . ' con el perfil: ' . ($rolesAsignados !== [] ? implode(', ', $rolesAsignados) : 'sin perfil asignado') . '.',
                    [],
                    [
                        'nombre' => $user->nombre,
                        'usuario' => $user->usuario,
                        'correo' => $user->correo,
                        'telefono' => $user->telefono,
                        'activo' => $user->activo,
                        'roles' => $rolesAsignados,
                    ]
                );
                DB::commit();
                return redirect()->route('sistema.users.create')
                    ->with('success', 'Usuario creado con éxito.');
            }

            DB::rollBack();
            return redirect()->route('sistema.users.create')
                ->with('error', 'Ocurrió un error al intentar registrar el usuario.');
        } catch (Throwable $e) { //$e->getMessage();
            DB::rollBack();
            return redirect()->route('user.create')->with('error', MessagesConstant::CATCH_ERROR);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(User $user)
    {
        $title_page = 'Usuario - Editar';
        $back_route = route('sistema.users.index');
        $roles = Role::all()->pluck('name', 'id');

        $breadcrumbs = [
            ['name' => 'Inicio', 'url' => route('home')],
            ['name' => 'Usuarios', 'url' => route('sistema.users.index')],
            ['name' => 'Editar', 'url' => ''] // Último breadcrumb no tiene URL, es el actual
        ];

        return view('user.edit', compact('title_page', 'breadcrumbs', 'user', 'roles'))
            ->with($this->datosAccesoCliente($user));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(UserUpdateRequest $request, User $user)
    {
        DB::beginTransaction();
        try {
            $rolesAntes = $user->roles()->pluck('name')->toArray();
            sort($rolesAntes);
            $antes = [
                'nombre' => $user->nombre,
                'usuario' => $user->usuario,
                'correo' => $user->correo,
                'telefono' => $user->telefono,
                'activo' => $user->activo,
                'roles' => $rolesAntes,
            ];
            // Solo se registra el hecho del cambio, nunca la clave ni su hash.
            $cambioClave = (bool) $request->get('password');

            if ($user->id > 1) {
                $user->nombre = $request->get('nombres');
                $user->usuario = $request->get('usuario');
                $user->activo = $request->get('activo');
            }

            $user->correo = $request->get('email');
            $user->telefono = $request->get('telefono');

            if ($request->get('password')) {
                $user->clave = bcrypt($request->get('password'));
            }

            if ($user->save()) {
                $user->roles()->sync($request->get('perfil'));
                $this->sincronizarAccesoCliente($user, $request);
                $rolesDespues = $user->roles()->pluck('name')->toArray();
                sort($rolesDespues);
                $completoDespues = [
                    'nombre' => $user->nombre,
                    'usuario' => $user->usuario,
                    'correo' => $user->correo,
                    'telefono' => $user->telefono,
                    'activo' => $user->activo,
                    'roles' => $rolesDespues,
                ];
                if ($cambioClave) {
                    $completoDespues['clave_cambiada'] = true;
                }
                // Solo los campos que cambian; los roles siempre, que es el rastro de la escalada.
                $antesDiff = [];
                $despuesDiff = [];
                foreach ($completoDespues as $campo => $valor) {
                    if ($campo === 'clave_cambiada') {
                        $despuesDiff[$campo] = $valor;
                        continue;
                    }
                    if ($campo === 'roles' || $antes[$campo] != $valor) {
                        $antesDiff[$campo] = $antes[$campo];
                        $despuesDiff[$campo] = $valor;
                    }
                }
                $mensaje = 'Se actualizó el usuario ' . $user->usuario . '.';
                if ($cambioClave) {
                    $mensaje .= ' Se cambió la clave.';
                }
                if ($rolesAntes != $rolesDespues) {
                    $mensaje .= ' Roles: ' . implode(', ', $rolesAntes) . ' → ' . implode(', ', $rolesDespues) . '.';
                }
                LogService::auditar('actualizar', 'user', $user->id, $mensaje, $antesDiff, $despuesDiff);
                DB::commit();
                return redirect()->route('sistema.users.edit', $user->id)->with('success', 'Datos actualizados con éxito.');
            } else {
                DB::rollBack();
                return redirect()->route('sistema.users.edit', $user->id)->with('error', 'Ocurrió un error al intentar actializar la informacón.');
            }
        } catch (Throwable $e) {
            DB::rollBack();
            return redirect()->route('sistema.users.edit', $user->id)->with('error', MessagesConstant::CATCH_ERROR);
        }
    }

    public function updatePerfil(PerfilUserUpdateRequest $request, User $user)
    {
        // Un usuario sólo puede actualizar su propio perfil: sin esto
        // cualquier autenticado (incluido un Cliente externo) podía
        // cambiar la clave de otro usuario conociendo su id.
        abort_unless((int) Auth::id() === (int) $user->id, 403);

        DB::beginTransaction();
        try {
            // Solo se registra el hecho del cambio, nunca la clave ni su hash.
            $cambioClave = (bool) $request->get('password');
            $correoAntes = $user->correo;
            $telefonoAntes = $user->telefono;
            if ($request->get('password')) {
                $user->clave = bcrypt($request->get('password'));
            }
            if ($request->get('correo')) {
                $user->correo = $request->get('correo');
            }
            if ($request->get('telefono')) {
                $user->telefono = $request->get('telefono');
            }
            if ($user->save()) {
                if ($cambioClave) {
                    LogService::auditar(
                        'cambiar_clave',
                        'user',
                        $user->id,
                        'El usuario ' . $user->usuario . ' cambió su clave.',
                        [],
                        ['clave_cambiada' => true]
                    );
                } elseif ($user->correo !== $correoAntes || $user->telefono !== $telefonoAntes) {
                    LogService::auditar(
                        'actualizar',
                        'user',
                        $user->id,
                        'El usuario ' . $user->usuario . ' actualizó su perfil.',
                        ['correo' => $correoAntes, 'telefono' => $telefonoAntes],
                        ['correo' => $user->correo, 'telefono' => $user->telefono]
                    );
                }
                DB::commit();
                return redirect()->route('perfil.show')->with('success', 'Datos actualizados con éxito.');
            }
        } catch (Throwable $e) {
            DB::rollBack();
            return redirect()->route('perfil')->with('error', MessagesConstant::CATCH_ERROR);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if ($id > 1) {
            $modelo = User::with('roles')->find($id);
            if ($modelo) {
                // La auditoria es el unico rastro: se guarda ANTES del delete y sin el hash de la clave.
                LogService::auditar(
                    'eliminar',
                    'user',
                    $modelo->id,
                    'Se eliminó el usuario ' . $modelo->usuario . '.',
                    [
                        'nombre' => $modelo->nombre,
                        'usuario' => $modelo->usuario,
                        'correo' => $modelo->correo,
                        'telefono' => $modelo->telefono,
                        'activo' => $modelo->activo,
                        'roles' => $modelo->roles->pluck('name')->toArray(),
                    ],
                    []
                );
                if ($modelo->delete()) {
                    return response()->json(['success' => true, 'message' => 'Registro eliminado correctamente.']);
                }

                return response()->json(['success' => false, 'message' => 'Error al intentar eliminar el registro.']);
            }

            return response()->json(['success' => false, 'message' => 'Error al intentar eliminar el registro.']);
        } else {
            return response()->json(['success' => false, 'message' => 'Acción no permitida, por seguridad el usuario Administrador no puede ser eliminado.']);
        }
    }

    public function buscar(Request $request)
    {
        if ($request->ajax()) {
            $buscar = $request->text;
            $output = "";

            $users = User::with('roles')->where(function ($query) use ($buscar) {
                $query->where('nombre', 'LIKE', '%' . $buscar . "%")
                    ->orWhere('correo', 'LIKE', '%' . $buscar . "%");
            })->orderBy('nombre', 'asc')
                ->get();

            if ($users) {
                foreach ($users as $user) {
                    $estado = $user->activo ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-danger">Inactivo</span>';
                    $output .= '<tr id="' . $user->id . '">' .
                        '<td class="align-middle">' . $user->id . '</td>' .
                        '<td class="align-middle text-capitalize">' . $user->nombre . '</td>' .
                        '<td class="align-middle">' . $user->usuario . '</td>' .
                        '<td class="align-middle">' . $user->roles()->first()->name . '</td>' .
                        '<td class="align-middle">' . $estado . '</td>' .
                        '<td class="align-middle table-actions">' .
                        '<div class="action-buttons">' .
                        '<a href="' . route('sistema.users.edit', $user->id) . '"
                                                    class="btn btn-secondary btn-sm btn-space"><i
                                                        class="fa-light fa-pen-to-square"></i> Editar</a>' .
                        '<a href="javascript:void(0);" class="btn btn-danger btn-sm delete-user"
                                                    id="' . $user->id . '"><i class="fa-solid fa-trash-can"></i>
                                                    Eliminar</a>' .
                        '</div>' .
                        '</td>' .
                        '</tr>';
                }

                if (empty($output)) {
                    $output .= '<tr>' .
                        '<td colspan="6" class="text-center">' .
                        '<span class="text-danger">No existen datos para mostrar.</span>' .
                        '</td>' .
                        '</tr>';
                }
                return Response($output);
            }
        }
    }

    /**
     * Datos del bloque "Acceso a proyectos" del formulario de usuario.
     */
    private function datosAccesoCliente(?User $user): array
    {
        $accesos = [];

        if ($user) {
            $accesos = $user->proyectos()->get()->map(function ($proyecto) {
                return [
                    'proyecto_id' => $proyecto->id,
                    'subproyecto' => (string) $proyecto->pivot->subproyecto,
                ];
            })->all();
        }

        $subproyectos_por_proyecto = [];
        foreach (array_unique(array_column($accesos, 'proyecto_id')) as $proyectoId) {
            $proyecto = Proyecto::find($proyectoId);
            if ($proyecto) {
                $subproyectos_por_proyecto[$proyectoId] = $proyecto->subproyectos_unicos->except([''])->all();
            }
        }

        return [
            'proyectos' => Proyecto::orderBy('nombre_proyecto')->pluck('nombre_proyecto', 'id'),
            'accesos' => $accesos,
            'subproyectos_por_proyecto' => $subproyectos_por_proyecto,
            // findByName() lanza RoleDoesNotExist si el rol aún no fue sembrado
            // (500 en Sistema > Usuarios). Sin rol no hay bloque cliente que mostrar.
            'rol_cliente_id' => Role::where('name', User::ROL_CLIENTE)->where('guard_name', 'web')->first()?->id,
        ];
    }

    /**
     * Reemplaza el alcance de proyectos del usuario.
     * Sólo aplica al perfil Cliente: con cualquier otro perfil el pivote queda vacío.
     */
    private function sincronizarAccesoCliente(User $user, Request $request): void
    {
        $user->proyectos()->detach();

        $perfil = Role::find($request->get('perfil'));

        if (! $perfil || $perfil->name !== User::ROL_CLIENTE) {
            return;
        }

        $filas = collect($request->input('accesos', []))
            ->filter(function ($fila) {
                return ! empty($fila['proyecto_id']);
            })
            ->map(function ($fila) {
                return [
                    'proyecto_id' => (int) $fila['proyecto_id'],
                    'subproyecto' => (string) ($fila['subproyecto'] ?? ''),
                ];
            })
            ->unique(function ($fila) {
                return $fila['proyecto_id'] . '|' . $fila['subproyecto'];
            });

        foreach ($filas as $fila) {
            $user->proyectos()->attach($fila['proyecto_id'], ['subproyecto' => $fila['subproyecto']]);
        }
    }

    /**
     * Subproyectos registrados de un proyecto (ajax del formulario de usuario).
     */
    public function subproyectosProyecto(Proyecto $proyecto)
    {
        return response()->json([
            'success' => true,
            'subproyectos' => $proyecto->subproyectos_unicos->except(['']),
        ]);
    }
}