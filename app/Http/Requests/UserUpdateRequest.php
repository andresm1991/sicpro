<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\Permission\Models\Role;

class UserUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rules = [
            'nombres' => 'required',
            'usuario' => 'required|unique:usuarios,usuario,' . $this->user->id,
            'perfil' => 'required',
            'activo' => 'required',
            'accesos' => 'nullable|array',
            'accesos.*.proyecto_id' => 'nullable|exists:proyectos,id',
            'accesos.*.subproyecto' => 'nullable|string|max:255',
        ];

        if ($this->get('password'))
            $rules = array_merge($rules, ['password' => 'min:8', 'confirm_password' => 'required|same:password']);

        return $rules;
    }

    /**
     * El perfil Cliente sólo tiene sentido con al menos un proyecto asignado.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $perfil = Role::find($this->get('perfil'));

            if (! $perfil || $perfil->name !== User::ROL_CLIENTE) {
                return;
            }

            $accesos = collect($this->input('accesos', []))
                ->filter(function ($acceso) {
                    return is_array($acceso) && ! empty($acceso['proyecto_id']);
                });

            if ($accesos->isEmpty()) {
                $validator->errors()->add('accesos', 'Asigne al menos un proyecto al perfil Cliente.');
            }
        });
    }

    public function messages()
    {
        return [
            'nombres.required' => 'Ingrese el nombre.',
            'usuario.required' => 'Ingrese el usuario.',
            'usuario.unique' => 'El usuario ingresado ya esta en uso.',
            'password.required' => 'Ingrese una contraseña.',
            'password.min' => 'La contraseña debe contener mínimo de :min caracteres.',
            'confirm_password.required' => 'Confirme la contraseña',
            'confirm_password.same' => 'Las contraseñas no coinciden.',
            'perfil.required' => 'Seleccione un Perfil para el Usuario.',
            'activo.required' => 'Seleccione una opción.'
        ];
    }
}
