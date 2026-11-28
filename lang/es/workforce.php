<?php

return [
    'leave_states' => ['requested' => 'Pendiente', 'approved' => 'Aprobada', 'denied' => 'Denegada', 'cancelled' => 'Cancelada'],
    'portions' => ['full' => 'Día completo', 'half' => 'Medio día', 'excluded' => 'Excluido'],
    'payroll' => ['open' => 'Abierto', 'closed' => 'Cerrado', 'imported' => 'Importada', 'draft' => 'Borrador', 'approved' => 'Aprobada', 'paid' => 'Pagada'],
    'auth_status' => ['verification-link-sent' => 'Se envió un nuevo enlace de verificación.'],
    'fields' => [
        'employee_code' => 'Código', 'company_id' => 'Empresa', 'identity_document' => 'C.I.',
        'identity_complement' => 'Complemento', 'date_of_birth' => 'Nacimiento', 'hire_date' => 'Ingreso',
        'seniority_date' => 'Antigüedad', 'termination_date' => 'Retiro', 'status' => 'Estado',
        'archived_at' => 'Archivado', 'full_name' => 'Nombre', 'sex' => 'Sexo', 'branch_id' => 'Sucursal',
        'position_id' => 'Cargo', 'phone' => 'Teléfono', 'email' => 'Correo', 'address' => 'Dirección',
        'reported_salary' => 'Salario reportado', 'balance' => 'Saldo', 'reason' => 'Motivo',
        'advance_flag' => 'Tipo de anticipo', 'default_advance' => 'Importe habitual del anticipo',
    ],
];
