const StudentCard = ({ estudiantes }) => {
    const [showPendingDialog, setShowPendingDialog] = React.useState(false);
    const [pendingObservation, setPendingObservation] = React.useState('');
    const [selectedStudentId, setSelectedStudentId] = React.useState(null);

    if (!estudiantes || estudiantes.length === 0) {
        return <div className="alert alert-info">No hay estudiantes para mostrar.</div>;
    }

    const handleAction = (studentId, action) => {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'estudiante_id';
        idInput.value = studentId;
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'accion';
        actionInput.value = action;
        
        form.appendChild(idInput);
        form.appendChild(actionInput);
        
        document.body.appendChild(form);
        form.submit();
    };

    const handlePendingSubmit = () => {
        const form = document.createElement('form');
        form.method = 'POST';
        
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'estudiante_id';
        idInput.value = selectedStudentId;
        
        const actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'accion';
        actionInput.value = 'pendiente';
        
        const observationInput = document.createElement('input');
        observationInput.type = 'hidden';
        observationInput.name = 'observacion';
        observationInput.value = pendingObservation;
        
        form.appendChild(idInput);
        form.appendChild(actionInput);
        form.appendChild(observationInput);
        
        document.body.appendChild(form);
        form.submit();
    };

    return (
        <div>
            {estudiantes.map((estudiante, index) => (
                <div key={index} className="card mb-3">
                    <div className="card-header d-flex justify-content-between align-items-start">
                        <h5 className="mb-0">{estudiante.apellidos}, {estudiante.nombres}</h5>
                        {estudiante.foto_estudiante && (
                            <img 
                                src={estudiante.foto_estudiante} 
                                alt="Foto del estudiante" 
                                className="ms-3"
                                style={{ width: '96px', height: '128px', objectFit: 'cover' }}
                            />
                        )}
                    </div>
                    <div className="card-body">
                        <p><strong>Curso:</strong> {estudiante.curso_ingreso}</p>
                        <p><strong>Entrevista DECE:</strong> {estudiante.entrevista_realizada ? 'Realizada' : 'No realizada'}</p>
                        <p><strong>Observaciones DECE:</strong> {estudiante.observaciones_dece}</p>
                        
                        <h6 className="mt-3">Evaluaciones Académicas:</h6>
                        {estudiante.evaluaciones.length > 0 ? (
                            <table className="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Materia</th>
                                        <th>Nota</th>
                                        <th>Observación</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {estudiante.evaluaciones.map((evaluacion, idx) => (
                                        <tr key={idx}>
                                            <td>{evaluacion.materia}</td>
                                            <td>{evaluacion.nota}</td>
                                            <td>{evaluacion.observacion}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        ) : (
                            <p>No hay evaluaciones registradas.</p>
                        )}
                        
                        <div className="mt-3">
                            <button 
                                onClick={() => handleAction(estudiante.id, 'aprobar')} 
                                className="btn btn-success me-2"
                            >
                                Aprobar
                            </button>
                            <button 
                                onClick={() => handleAction(estudiante.id, 'rechazar')} 
                                className="btn btn-danger me-2"
                            >
                                Reprobar
                            </button>
                            <button 
                                onClick={() => {
                                    setSelectedStudentId(estudiante.id);
                                    setShowPendingDialog(true);
                                }} 
                                className="btn btn-warning"
                            >
                                Pendiente
                            </button>
                        </div>
                    </div>
                </div>
            ))}

            {showPendingDialog && (
                <div className="modal show d-block" tabIndex="-1">
                    <div className="modal-dialog">
                        <div className="modal-content">
                            <div className="modal-header">
                                <h5 className="modal-title">Agregar Observación</h5>
                                <button type="button" className="btn-close" onClick={() => setShowPendingDialog(false)}></button>
                            </div>
                            <div className="modal-body">
                                <textarea 
                                    className="form-control"
                                    value={pendingObservation}
                                    onChange={(e) => setPendingObservation(e.target.value)}
                                    rows={4}
                                    placeholder="Ingrese la observación..."
                                />
                            </div>
                            <div className="modal-footer">
                                <button type="button" className="btn btn-secondary" onClick={() => setShowPendingDialog(false)}>
                                    Cancelar
                                </button>
                                <button type="button" className="btn btn-primary" onClick={handlePendingSubmit}>
                                    Guardar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
};

export default StudentCard;