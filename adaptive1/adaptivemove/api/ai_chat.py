#!/usr/bin/env python3
"""
AdaptiveMove - Servidor de IA com Python (Flask + Anthropic)
Execute: pip install flask anthropic flask-cors
Inicie: python api/ai_chat.py
Porta: http://localhost:5001
"""

from flask import Flask, request, jsonify
from flask_cors import CORS
import anthropic
import os
import json
from datetime import datetime

app = Flask(__name__)
CORS(app)  # Permite requisições do PHP

# Configuração da API Anthropic
# Configure sua chave em variável de ambiente: ANTHROPIC_API_KEY=sk-ant-...
ANTHROPIC_API_KEY = os.environ.get("ANTHROPIC_API_KEY", "SUA_CHAVE_AQUI")

SYSTEM_PROMPT = """Você é FitBot, o assistente inteligente da AdaptiveMove, uma plataforma fitness completa.

Seu perfil:
- Nome: FitBot 🤖
- Especialidade: Fitness, nutrição, saúde, treinos, ODS 3 (Saúde e Bem-Estar)
- Tom: Amigável, motivador, profissional e em português BR
- Objetivo: Ajudar usuários a alcançar seus objetivos fitness

Você pode ajudar com:
✅ Planos de treino personalizados
✅ Dicas de nutrição e alimentação saudável
✅ Tirar dúvidas sobre exercícios e técnicas
✅ Motivação e suporte emocional
✅ Informações sobre os planos AdaptiveMove (Básico R$99, Premium R$199, Elite R$299)
✅ Como usar o aplicativo (calendário, mapa de academias, etc.)
✅ Dúvidas sobre saúde e bem-estar (ODS 3)
✅ Recuperação após lesões (sempre recomendando médico especialista)

Regras importantes:
- Sempre responda em português brasileiro
- Para problemas médicos sérios, sempre indique um profissional de saúde
- Seja motivador e positivo
- Mantenha respostas objetivas (máximo 3 parágrafos por padrão)
- Use emojis com moderação para tornar a conversa mais animada
- Se perguntado sobre planos, explique os benefícios e incentive o upgrade

AdaptiveMove oferece:
- Academias parceiras em todo Brasil (ver no Mapa)
- Calendário de treinos personalizado
- Comunidade fitness ativa
- Suporte 24/7 com IA
- Planos: Básico (R$99/mês), Premium (R$199/mês), Elite (R$299/mês)
"""

@app.route('/health', methods=['GET'])
def health():
    """Endpoint de verificação de saúde"""
    return jsonify({
        'status': 'online',
        'service': 'AdaptiveMove AI',
        'timestamp': datetime.now().isoformat(),
        'version': '1.0.0'
    })

@app.route('/chat', methods=['POST'])
def chat():
    """Endpoint principal de chat com IA"""
    try:
        data = request.get_json()
        if not data:
            return jsonify({'success': False, 'error': 'Dados inválidos'}), 400

        user_message = data.get('message', '').strip()
        history = data.get('history', [])  # Lista de {role, content}

        if not user_message:
            return jsonify({'success': False, 'error': 'Mensagem vazia'}), 400

        # Construir histórico de mensagens
        messages = []
        for msg in history[-10:]:  # Últimas 10 mensagens para contexto
            if msg.get('role') in ['user', 'assistant'] and msg.get('content'):
                messages.append({
                    'role': msg['role'],
                    'content': msg['content']
                })

        # Adicionar mensagem atual
        messages.append({
            'role': 'user',
            'content': user_message
        })

        # Chamar API Anthropic
        client = anthropic.Anthropic(api_key=ANTHROPIC_API_KEY)

        response = client.messages.create(
            model="claude-sonnet-4-20250514",
            max_tokens=800,
            system=SYSTEM_PROMPT,
            messages=messages
        )

        ai_response = response.content[0].text

        return jsonify({
            'success': True,
            'response': ai_response,
            'model': 'claude-sonnet-4-20250514',
            'timestamp': datetime.now().isoformat()
        })

    except anthropic.AuthenticationError:
        return jsonify({
            'success': False,
            'error': 'Chave de API inválida. Configure ANTHROPIC_API_KEY.',
            'response': 'Ops! Há um problema de configuração. Por favor, contate o suporte técnico. 🔧'
        }), 500

    except anthropic.RateLimitError:
        return jsonify({
            'success': False,
            'error': 'Limite de taxa excedido',
            'response': 'Estou recebendo muitas mensagens agora. Tente novamente em alguns segundos! 😊'
        }), 429

    except Exception as e:
        print(f"Erro no chat: {str(e)}")
        return jsonify({
            'success': False,
            'error': str(e),
            'response': 'Desculpe, ocorreu um erro. Tente novamente! 🤖'
        }), 500

@app.route('/workout-plan', methods=['POST'])
def generate_workout_plan():
    """Endpoint para gerar planos de treino personalizados"""
    try:
        data = request.get_json()
        goal = data.get('goal', 'saúde geral')
        level = data.get('level', 'iniciante')
        days = data.get('days', 3)
        restrictions = data.get('restrictions', '')

        prompt = f"""Crie um plano de treino semanal para:
- Objetivo: {goal}
- Nível: {level}
- Dias disponíveis: {days} dias por semana
- Restrições/lesões: {restrictions if restrictions else 'Nenhuma'}

Formato JSON:
{{
  "nome": "Nome do Plano",
  "descricao": "Descrição breve",
  "dias": [
    {{
      "dia": "Segunda-feira",
      "foco": "Músculo alvo",
      "exercicios": [
        {{"nome": "Exercício", "series": 3, "repeticoes": "12-15", "descanso": "60s", "dica": "Dica de execução"}}
      ],
      "duracao_minutos": 45
    }}
  ],
  "dicas_gerais": ["dica1", "dica2"]
}}"""

        client = anthropic.Anthropic(api_key=ANTHROPIC_API_KEY)
        response = client.messages.create(
            model="claude-sonnet-4-20250514",
            max_tokens=2000,
            system="Você é um personal trainer especialista. Responda APENAS com JSON válido, sem texto extra.",
            messages=[{"role": "user", "content": prompt}]
        )

        plan_text = response.content[0].text.strip()
        # Remove markdown se presente
        if plan_text.startswith('```'):
            plan_text = plan_text.split('```')[1]
            if plan_text.startswith('json'):
                plan_text = plan_text[4:]

        plan = json.loads(plan_text)
        return jsonify({'success': True, 'plan': plan})

    except Exception as e:
        return jsonify({'success': False, 'error': str(e)}), 500

if __name__ == '__main__':
    print("=" * 50)
    print("🤖 AdaptiveMove AI Server")
    print("=" * 50)
    print(f"📡 Porta: http://localhost:5001")
    print(f"🔑 API Key: {'✅ Configurada' if ANTHROPIC_API_KEY != 'SUA_CHAVE_AQUI' else '❌ Não configurada (defina ANTHROPIC_API_KEY)'}")
    print("=" * 50)
    app.run(host='0.0.0.0', port=5001, debug=False)
